<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** E-mails du compte : lien de réinitialisation et avis de changement de mot de passe. */
final readonly class AccountMailer
{
    public function __construct(
        private MailerInterface $mailer,
        #[Autowire(env: 'MAILER_FROM')]
        private string $from,
        /** Adresse publique du site, jamais déduite de l'en-tête Host d'une requête (lien empoisonné). */
        #[Autowire(env: 'PUBLIC_URL')]
        private string $publicUrl,
    ) {
    }

    public function sendResetLink(User $user, string $token): void
    {
        $link = rtrim($this->publicUrl, '/').'/reinitialiser-mot-de-passe?jeton='.$token;

        $this->send($user, 'Réinitialiser votre mot de passe', [
            "Vous avez demandé à réinitialiser votre mot de passe sur « À quoi on joue\u{a0}? ».",
            "Ce lien est valable une heure et ne sert qu'une fois :",
            $link,
            "Si vous n'êtes pas à l'origine de cette demande, ignorez ce message : votre mot de passe reste inchangé.",
        ], $link, 'Choisir un nouveau mot de passe');
    }

    public function sendVerificationLink(User $user, string $token): void
    {
        $link = rtrim($this->publicUrl, '/').'/verifier-adresse?jeton='.$token;

        $this->send($user, 'Confirmez votre adresse e-mail', [
            "Bienvenue sur « À quoi on joue\u{a0}? » ! Une dernière étape : confirmer que cette adresse est bien la vôtre.",
            'Ce lien est valable sept jours et ne sert qu\'une fois :',
            $link,
            "Si vous n'avez pas créé de compte, ignorez ce message : sans confirmation, le compte est supprimé au bout de quatorze jours.",
        ], $link, 'Confirmer mon adresse');
    }

    public function sendPasswordChanged(User $user): void
    {
        $this->send($user, 'Votre mot de passe a été modifié', [
            "Le mot de passe de votre compte « À quoi on joue\u{a0}? » vient d'être modifié.",
            "Si ce n'est pas vous, utilisez « Mot de passe oublié » sans attendre, puis prévenez l'association.",
        ]);
    }

    /**
     * @param list<string> $lines
     */
    private function send(User $user, string $subject, array $lines, ?string $link = null, ?string $linkLabel = null): void
    {
        $html = '<p>'.implode('</p><p>', array_map(static fn (string $line): string => htmlspecialchars($line, \ENT_QUOTES), $lines)).'</p>';
        if (null !== $link) {
            $html = str_replace(htmlspecialchars($link, \ENT_QUOTES), '<a href="'.htmlspecialchars($link, \ENT_QUOTES).'">'.htmlspecialchars((string) $linkLabel, \ENT_QUOTES).'</a>', $html);
        }

        $this->mailer->send(
            (new Email())
                ->from(new Address($this->from, "À quoi on joue\u{a0}?"))
                ->to($user->getEmail())
                ->subject($subject)
                ->text(implode("\n\n", $lines))
                ->html($html),
        );
    }
}
