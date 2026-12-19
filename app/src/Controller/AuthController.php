<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\InvitationCode;
use App\Entity\User;
use App\Membership\AdhesionThrottledException;
use App\Membership\AdhesionUnavailableException;
use App\Membership\MembershipVerifier;
use App\Membership\RegistrationMode;
use App\Membership\RegistrationPolicy;
use App\Repository\InvitationCodeRepository;
use App\Repository\UserRepository;
use App\Security\Captcha;
use App\Service\AccountMailer;
use App\Service\JwtService;
use App\Service\UserTokens;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

class AuthController extends AbstractController
{
    use CurrentUser;

    private const INVALID_CODE = "Code d'invitation invalide ou expiré.";

    /**
     * Dit au formulaire d'inscription par quelle voie on entre (`adhesion`, `code` ou `libre`) et si les trois
     * formulaires d'accès portent le widget anti-robot (`captcha`).
     */
    #[Route('/api/auth/registration', name: 'api_auth_registration', methods: ['GET'])]
    public function registration(RegistrationPolicy $policy, Captcha $captcha): JsonResponse
    {
        return $this->json(['mode' => $policy->mode()->value, 'captcha' => $captcha->isEnabled()]);
    }

    /** Défi anti-robot signé pour le widget ; chaque appel en rend un neuf. Sans secret, rien à résoudre. */
    #[Route('/api/auth/captcha', name: 'api_auth_captcha', methods: ['GET'])]
    public function captchaChallenge(Captcha $captcha): JsonResponse
    {
        if (!$captcha->isEnabled()) {
            return $this->json(['error' => 'Vérification anti-robot désactivée.'], 404);
        }
        $response = $this->json($captcha->challenge());
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    #[Route('/api/auth/register', name: 'api_auth_register', methods: ['POST'])]
    public function register(
        Request $request,
        UserRepository $userRepository,
        EntityManagerInterface $em,
        RateLimiterFactoryInterface $registerLimiter,
        InvitationCodeRepository $invitations,
        UserTokens $tokens,
        AccountMailer $mailer,
        RegistrationPolicy $policy,
        MembershipVerifier $verifier,
        Captcha $captcha,
    ): JsonResponse {
        $ip = $request->getClientIp() ?? 'inconnue';
        $limit = $registerLimiter->create($ip)->consume();
        if (!$limit->isAccepted()) {
            return $this->tooManyAttempts($limit);
        }

        $data = json_decode($request->getContent(), true);
        $data = \is_array($data) ? $data : [];
        if (!$captcha->verify($data['altchaPayload'] ?? null)) {
            return $this->captchaFailed();
        }
        $email = trim(strtolower((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');

        if ('' === $email || !filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            return $this->json(['error' => 'Adresse e-mail invalide.'], 422);
        }

        if (\strlen($password) < 8) {
            return $this->json(['error' => 'Le mot de passe doit contenir au moins 8 caractères.'], 422);
        }

        if ($userRepository->findByEmail($email)) {
            return $this->json(['error' => 'Un compte existe déjà avec cet e-mail.'], 409);
        }

        // Un code est exigé selon le mode, et vérifié dès qu'il est fourni. L'erreur est la même dans tous
        // les cas : elle ne dit pas si le code existe, ni s'il était obligatoire.
        $mode = $policy->mode();
        $code = trim((string) ($data['code'] ?? ''));
        $dispensed = false;
        if ('' !== $code) {
            $usable = $invitations->usable($code);
            if (null === $usable) {
                return $this->json(['error' => self::INVALID_CODE], 422);
            }
            $dispensed = $usable['dispense'];
        } elseif (RegistrationMode::Code === $mode) {
            return $this->json(['error' => self::INVALID_CODE], 422);
        }

        // Adhésion : seul appel externe de l'inscription, fait avant toute écriture pour qu'une panne d'edj ne
        // crée rien et ne consomme aucun code. L'e-mail d'adhésion sert à cet appel et nulle part ailleurs.
        $membership = null;
        if (RegistrationMode::Adhesion === $mode && !$dispensed) {
            try {
                $membership = $verifier->verify(
                    (string) ($data['membershipNumber'] ?? ''),
                    (string) ($data['membershipEmail'] ?? ''),
                    $ip,
                );
            } catch (AdhesionThrottledException $e) {
                return $this->tooManyAttemptsFor($e->retryAfter);
            } catch (AdhesionUnavailableException) {
                return $this->json(['error' => MembershipVerifier::UNAVAILABLE_MESSAGE], 503);
            }
            if (null === $membership) {
                return $this->json(['error' => MembershipVerifier::REFUSED_MESSAGE], 422);
            }
        }

        $user = (new User())
            ->setEmail($email)
            ->setPasswordHash(password_hash($password, \PASSWORD_BCRYPT, ['cost' => 12]));
        if (null !== $membership) {
            $user->attachMembership($membership->number, $membership->validUntil);
        }

        // Usage consommé et compte créé dans la même transaction : un échec n'use pas le code.
        try {
            $accepted = $em->wrapInTransaction(static function () use ($code, $invitations, $user, $em, $mode, $membership): bool {
                if ('' !== $code) {
                    $used = $invitations->consume($code);
                    if (null === $used) {
                        return false;
                    }
                    // Le code a pu perdre sa dispense entre la lecture et l'usage : sans adhésion, on s'arrête.
                    if (RegistrationMode::Adhesion === $mode && !$used['dispense'] && null === $membership) {
                        // Exception, pas « false » : la transaction doit annuler l'usage déjà consommé.
                        throw new \DomainException('Adhésion requise.');
                    }
                    $user->setRole($used['role'])
                        ->setIsAnimator($used['animator'])
                        ->setMembershipExempt($used['dispense'])
                        ->setInvitationCode($em->getReference(InvitationCode::class, $used['id']));
                }
                $em->persist($user);
                $em->flush();

                return true;
            });
        } catch (\DomainException) {
            return $this->json(['error' => MembershipVerifier::REFUSED_MESSAGE], 422);
        } catch (UniqueConstraintViolationException) {
            // Concurrence : le numéro (ou l'adresse) vient d'être pris entre le contrôle et l'écriture.
            if (null !== $membership) {
                $verifier->recordFailure($membership->number, $ip);

                return $this->json(['error' => MembershipVerifier::REFUSED_MESSAGE], 422);
            }

            return $this->json(['error' => 'Un compte existe déjà avec cet e-mail.'], 409);
        }
        if (!$accepted) {
            return $this->json(['error' => self::INVALID_CODE], 422);
        }

        // Pas de session avant d'avoir prouvé que l'adresse est la sienne : le lien arrive par e-mail.
        $this->sendVerification($user, $tokens, $mailer);

        return $this->json([
            'verificationRequired' => true,
            'message' => 'Compte créé. Un e-mail de confirmation vient de vous être envoyé.',
        ], 201);
    }

    /** Confirme l'adresse avec le lien reçu, et ouvre la session : c'est la preuve qu'on cherchait. */
    #[Route('/api/auth/verify-email', name: 'api_auth_verify_email', methods: ['POST'])]
    public function verifyEmail(
        Request $request,
        UserRepository $userRepository,
        UserTokens $tokens,
        EntityManagerInterface $em,
        JwtService $jwt,
        RateLimiterFactoryInterface $passwordResetLimiter,
    ): JsonResponse {
        $limit = $passwordResetLimiter->create('verify-'.($request->getClientIp() ?? 'inconnue'))->consume();
        if (!$limit->isAccepted()) {
            return $this->tooManyAttempts($limit);
        }

        $data = json_decode($request->getContent(), true);
        $token = trim((string) (\is_array($data) ? ($data['token'] ?? '') : ''));

        $userId = '' !== $token ? $tokens->consume($token, UserTokens::EMAIL_VERIFICATION) : null;
        $user = null !== $userId ? $userRepository->find($userId) : null;
        if (null === $user) {
            return $this->json(['error' => 'Lien invalide ou expiré. Demandez-en un nouveau.'], 422);
        }

        $user->markEmailVerified();
        $em->flush();

        return $this->json(['token' => $jwt->generateToken($user), 'user' => $user]);
    }

    /** Renvoie le lien de confirmation. Réponse identique que le compte existe, soit confirmé ou non. */
    #[Route('/api/auth/resend-verification', name: 'api_auth_resend_verification', methods: ['POST'])]
    public function resendVerification(
        Request $request,
        UserRepository $userRepository,
        UserTokens $tokens,
        AccountMailer $mailer,
        RateLimiterFactoryInterface $passwordResetLimiter,
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);
        $email = trim(strtolower((string) (\is_array($data) ? ($data['email'] ?? '') : '')));

        $byAddress = $passwordResetLimiter->create('ip-'.($request->getClientIp() ?? 'inconnue'))->consume();
        $byEmail = $passwordResetLimiter->create('verification-'.sha1($email))->consume();
        if (!$byAddress->isAccepted() || !$byEmail->isAccepted()) {
            return $this->tooManyAttempts($byAddress->isAccepted() ? $byEmail : $byAddress);
        }

        $user = '' !== $email ? $userRepository->findByEmail($email) : null;
        if (null !== $user && !$user->isEmailVerified()) {
            $this->sendVerification($user, $tokens, $mailer);
        }

        return $this->json(['message' => 'Si un compte à confirmer existe avec cette adresse, un e-mail vient de lui être envoyé.'], 202);
    }

    private function sendVerification(User $user, UserTokens $tokens, AccountMailer $mailer): void
    {
        try {
            $mailer->sendVerificationLink($user, $tokens->issue($user, UserTokens::EMAIL_VERIFICATION));
        } catch (\Throwable) {
            // Un transport en panne ne doit pas faire échouer l'inscription : « renvoyer l'e-mail » reste possible.
        }
    }

    #[Route('/api/auth/login', name: 'api_auth_login', methods: ['POST'])]
    public function login(
        Request $request,
        UserRepository $userRepository,
        JwtService $jwt,
        RateLimiterFactoryInterface $loginLimiter,
        RateLimiterFactoryInterface $loginIpLimiter,
        RateLimiterFactoryInterface $loginAccountLimiter,
        Captcha $captcha,
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);
        $email = trim(strtolower($data['email'] ?? ''));
        $password = $data['password'] ?? '';

        // Chaque essai compte, réussi ou non : un limiteur qui ne compterait que les échecs
        // se laisserait contourner en alternant avec un compte valide.
        $ip = $request->getClientIp() ?? 'inconnue';
        $limit = $loginIpLimiter->create($ip)->consume();
        $limitPair = $loginLimiter->create($ip.'|'.$email)->consume();
        // Plafond par compte, toutes adresses confondues : un réseau d'adresses ne contourne pas les deux autres.
        $limitAccount = $loginAccountLimiter->create('compte-'.sha1($email))->consume();
        foreach ([$limit, $limitPair, $limitAccount] as $refused) {
            if (!$refused->isAccepted()) {
                return $this->tooManyAttempts($refused);
            }
        }

        // Après les limiteurs : un robot refusé par le captcha consomme quand même ses essais.
        if (!$captcha->verify(\is_array($data) ? ($data['altchaPayload'] ?? null) : null)) {
            return $this->captchaFailed();
        }

        $user = $userRepository->findByEmail($email);

        // password_verify même si le compte n'existe pas : le temps de réponse ne révèle pas l'e-mail.
        $hash = $user?->getPasswordHash() ?? '$2y$12$0123456789012345678901uJ0Tn1Q2yQ7Z3b2m0m5c0m0m0m0m0m0';
        if (!password_verify($password, $hash) || !$user) {
            return $this->json(['error' => 'E-mail ou mot de passe incorrect.'], 401);
        }

        // Le mot de passe est bon : on peut dire que l'adresse reste à confirmer sans rien révéler à un tiers.
        if (!$user->isEmailVerified()) {
            return $this->json([
                'error' => 'Adresse e-mail non confirmée. Ouvrez le lien reçu par e-mail, ou demandez-en un nouveau.',
                'code' => 'email_not_verified',
            ], 403);
        }

        return $this->json([
            'token' => $jwt->generateToken($user),
            'user' => $user,
        ]);
    }

    /** La preuve ALTCHA manque, est périmée (5 min, un seul usage) ou refusée : le front relance le widget. */
    private function captchaFailed(): JsonResponse
    {
        return $this->json(['error' => 'Vérification anti-robot échouée, réessayez.', 'code' => 'captcha_failed'], 422);
    }

    private function tooManyAttempts(RateLimit $limit): JsonResponse
    {
        return $this->tooManyAttemptsFor($limit->getRetryAfter()->getTimestamp() - time());
    }

    private function tooManyAttemptsFor(int $seconds): JsonResponse
    {
        return $this->json(
            ['error' => 'Trop de tentatives. Réessayez dans quelques minutes.'],
            429,
            ['Retry-After' => (string) max(1, $seconds)],
        );
    }

    /**
     * Mot de passe oublié. La réponse est la même que le compte existe ou non : elle ne révèle pas
     * quelles adresses sont inscrites. Le lien arrive par e-mail, jamais dans la réponse.
     */
    #[Route('/api/auth/forgot-password', name: 'api_auth_forgot_password', methods: ['POST'])]
    public function forgotPassword(
        Request $request,
        UserRepository $userRepository,
        UserTokens $tokens,
        AccountMailer $mailer,
        RateLimiterFactoryInterface $passwordResetLimiter,
        Captcha $captcha,
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);
        $email = trim(strtolower((string) (\is_array($data) ? ($data['email'] ?? '') : '')));

        $byAddress = $passwordResetLimiter->create('ip-'.($request->getClientIp() ?? 'inconnue'))->consume();
        $byEmail = $passwordResetLimiter->create('mail-'.sha1($email))->consume();
        if (!$byAddress->isAccepted() || !$byEmail->isAccepted()) {
            return $this->tooManyAttempts($byAddress->isAccepted() ? $byEmail : $byAddress);
        }

        if (!$captcha->verify(\is_array($data) ? ($data['altchaPayload'] ?? null) : null)) {
            return $this->captchaFailed();
        }

        $user = '' !== $email ? $userRepository->findByEmail($email) : null;
        if (null !== $user) {
            try {
                $mailer->sendResetLink($user, $tokens->issue($user, UserTokens::PASSWORD_RESET));
            } catch (\Throwable) {
                // Un transport en panne ne doit pas se voir de l'extérieur : la réponse reste identique.
            }
        }

        return $this->json(['message' => 'Si un compte existe avec cette adresse, un e-mail vient de lui être envoyé.'], 202);
    }

    #[Route('/api/auth/reset-password', name: 'api_auth_reset_password', methods: ['POST'])]
    public function resetPassword(
        Request $request,
        UserRepository $userRepository,
        UserTokens $tokens,
        AccountMailer $mailer,
        EntityManagerInterface $em,
        RateLimiterFactoryInterface $passwordResetLimiter,
    ): JsonResponse {
        $limit = $passwordResetLimiter->create('reset-'.($request->getClientIp() ?? 'inconnue'))->consume();
        if (!$limit->isAccepted()) {
            return $this->tooManyAttempts($limit);
        }

        $data = json_decode($request->getContent(), true);
        $data = \is_array($data) ? $data : [];
        $token = trim((string) ($data['token'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        if (\strlen($password) < 8) {
            return $this->json(['error' => 'Le mot de passe doit contenir au moins 8 caractères.'], 422);
        }

        $userId = '' !== $token ? $tokens->consume($token, UserTokens::PASSWORD_RESET) : null;
        $user = null !== $userId ? $userRepository->find($userId) : null;
        if (null === $user) {
            return $this->json(['error' => 'Lien invalide ou expiré. Demandez-en un nouveau.'], 422);
        }

        // Recevoir ce lien prouve que l'adresse est la sienne : la confirmation vient avec.
        $user->changePasswordHash(password_hash($password, \PASSWORD_BCRYPT, ['cost' => 12]))->markEmailVerified();
        $em->flush();
        try {
            $mailer->sendPasswordChanged($user);
        } catch (\Throwable) {
        }

        return $this->json(['message' => 'Mot de passe modifié. Vous pouvez vous connecter.']);
    }

    /**
     * Renouvelle la session en cours (jeton de 8 h) sans redemander le mot de passe, jusqu'à 30 jours après
     * la connexion d'origine. Un jeton expiré, révoqué ou d'un compte non confirmé n'arrive jamais ici : le
     * pare-feu en a fait un visiteur, et `access_control` répond 401.
     */
    #[Route('/api/auth/refresh', name: 'api_auth_refresh', methods: ['POST'])]
    public function refresh(Request $request, JwtService $jwt): JsonResponse
    {
        $user = $this->appUser();
        $payload = $jwt->payloadFromRequest($request);
        if (null === $user || null === $payload) {
            return $this->json(['error' => 'Non authentifié.'], 401);
        }

        $token = $jwt->renew($user, $payload);
        if (null === $token) {
            return $this->json(['error' => 'Session expirée : reconnectez-vous.'], 401);
        }

        return $this->json(['token' => $token, 'user' => $user]);
    }

    #[Route('/api/auth/me', name: 'api_auth_me', methods: ['GET'])]
    public function me(): JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Non authentifié.'], 401);
        }

        return $this->json($user);
    }
}
