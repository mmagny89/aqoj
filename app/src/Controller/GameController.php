<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Game;
use App\Repository\AssociationGameRepository;
use App\Repository\AssociationRecommendationRepository;
use App\Repository\ExplainerRepository;
use App\Repository\GameRepository;
use App\Repository\UserGameRepository;
use App\Repository\UserPreferenceRepository;
use App\Service\ActionVerbs;
use App\Service\AudienceFamilies;
use App\Service\BggApiService;
use App\Service\ContextFilters;
use App\Service\GameEnrichmentService;
use App\Service\GameSummary;
use App\Service\RecommendationService;
use App\Service\UniverseResolver;
use App\Translation\DescriptionTranslator;
use App\Video\RuleVideoReader;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

class GameController extends AbstractController
{
    use CurrentUser;

    #[Route('/api/library', name: 'api_library', methods: ['GET'])]
    public function library(
        Request $request,
        GameRepository $repository,
        UserGameRepository $userGameRepository,
    ): JsonResponse {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }

        $page = max(1, $request->query->getInt('page', 1));

        // played=1 → notés (joués), played=0 → non notés, absent → tous
        $playedParam = $request->query->has('played')
            ? ($request->query->getBoolean('played') ? true : false)
            : null;

        // isExpansion=1 → extensions seulement, isExpansion=0 → jeux de base seulement, absent → tous
        $isExpansionParam = $request->query->has('isExpansion')
            ? ($request->query->getBoolean('isExpansion') ? true : false)
            : null;

        $games = $repository->findByUserCollection($user, $page, 50, $playedParam, $isExpansionParam);
        $countBase = $repository->countUserCollection($user, $playedParam, false);
        $countExpansion = $repository->countUserCollection($user, $playedParam, true);
        $total = match ($isExpansionParam) {
            true => $countExpansion,
            false => $countBase,
            null => $countBase + $countExpansion,
        };
        $userRatings = $userGameRepository->getBggUserRatings($user);

        return $this->json([
            'games' => $games,
            'bggUsername' => $user->getBggUsername(),
            'total' => $total,
            'counts' => ['base' => $countBase, 'expansion' => $countExpansion],
            'hasMore' => 50 === \count($games),
            'userRatings' => $userRatings,
            'origins' => (object) $userGameRepository->getOrigins($user),
        ]);
    }

    #[Route('/api/games', name: 'api_games_list', methods: ['GET'])]
    public function list(GameRepository $repository): JsonResponse
    {
        return $this->json($repository->findByCriteria(null, null));
    }

    /** 60 : divisible par 2, 3 et 4 colonnes, la dernière rangée de la grille est toujours pleine. */
    private const RECOMMENDATION_PAGE_SIZE = 60;

    #[Route('/api/games/recommendation', name: 'api_games_recommendation', methods: ['GET'])]
    public function recommendation(
        Request $request,
        RecommendationService $service,
    ): JsonResponse {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise pour les recommandations.'], 401);
        }

        $criteria = [
            'players' => $request->query->getInt('players') ?: null,
            'maxTime' => $request->query->getInt('maxTime') ?: null,
            // `families=` : les huit familles grand public ; `verbs=` : les treize verbes. Une clé inconnue est ignorée.
            'families' => [
                ...array_values(array_filter($request->query->all('families'), static fn ($k) => AudienceFamilies::isKey(\is_string($k) ? $k : null))),
                ...array_values(array_filter($request->query->all('verbs'), static fn ($k) => ActionVerbs::isVerb(\is_string($k) ? $k : null))),
            ],
            'categories' => $request->query->all('categories'),
            'difficulty' => $request->query->getString('difficulty'),
            'context' => ContextFilters::fromRequest($request),
            'showHidden' => $request->query->getBoolean('hidden'),
        ];

        $scope = $request->query->getString('scope', 'collection');
        $results = match ($scope) {
            'discover' => $service->recommendDiscover($user, $criteria),
            'library' => $service->recommendDiscover($user, $criteria, library: true),
            default => $service->recommend($user, $criteria),
        };

        // La liste complète est classée une fois ; la page n'en découpe qu'une tranche d'un seul type de fiche (jeux de base
        // par défaut, `type=expansion` pour les extensions) : une page de 60 donne toujours 60 résultats du type affiché.
        $totals = [
            'base' => \count(array_filter($results, static fn ($r) => !$r['game']->isExpansion())),
            'expansion' => \count(array_filter($results, static fn ($r) => $r['game']->isExpansion())),
        ];
        $type = 'expansion' === $request->query->getString('type') ? 'expansion' : 'base';
        $results = array_values(array_filter($results, static fn ($r) => $r['game']->isExpansion() === ('expansion' === $type)));

        $page = max(1, $request->query->getInt('page', 1));
        $slice = \array_slice($results, ($page - 1) * self::RECOMMENDATION_PAGE_SIZE, self::RECOMMENDATION_PAGE_SIZE);

        $why = $service->explainer($user);
        $feedback = $service->feedbackMap($user);

        return $this->json([
            'items' => array_map(static fn ($r) => [
                'game' => $r['game'],
                'score' => round($r['score'], 2),
                'reason' => $r['reason'],
                'why' => $why($r['game']),
                'feedback' => $feedback[$r['game']->getId()] ?? null,
            ], $slice),
            'total' => \count($results),
            'totals' => $totals,
            'page' => $page,
        ]);
    }

    #[Route('/api/games/home-reco', name: 'api_games_home_reco', methods: ['GET'])]
    public function homeRecommendations(
        Request $request,
        RecommendationService $service,
        UserPreferenceRepository $prefRepository,
    ): JsonResponse {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['recommendations' => [], 'families' => [], 'coldStart' => false, 'declared' => [], 'table' => null]);
        }

        $result = $service->recommendHomeDiscover($user, 'library' === $request->query->getString('scope'));

        $why = $service->explainer($user);
        $feedback = $service->feedbackMap($user);
        $serialize = static fn (array $list) => array_map(
            static fn ($r) => ['game' => $r['game'], 'reason' => $r['reason'], 'why' => $why($r['game']), 'feedback' => $feedback[$r['game']->getId()] ?? null],
            $list
        );

        $byDecade = [];
        foreach ($result['byDecade'] as $label => $list) {
            $byDecade[$label] = $serialize($list);
        }

        return $this->json([
            'families' => $result['families'],
            'recent' => $serialize($result['recent']),
            'byDecade' => $byDecade,
            'lazyDecades' => $result['lazyDecades'],
            'coldStart' => $result['coldStart'],
            'declared' => $result['declared'],
            'hasHistory' => $result['hasHistory'],
            'table' => $prefRepository->find($user->getId())?->getTable(),
        ]);
    }

    /** Les époques que `home-reco` laisse en `lazyDecades` : chargées quand le membre ouvre l'onglet « Par époque ». */
    #[Route('/api/games/home-decades', name: 'api_games_home_decades', methods: ['GET'])]
    public function homeDecades(Request $request, RecommendationService $service): JsonResponse
    {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['byDecade' => []]);
        }

        $labels = array_values(array_filter(
            explode(',', $request->query->getString('labels')),
            static fn (string $l): bool => '' !== $l,
        ));
        $result = $service->recommendHomeDecades($user, $labels, 'library' === $request->query->getString('scope'));

        $why = $service->explainer($user);
        $feedback = $service->feedbackMap($user);
        $byDecade = [];
        foreach ($result as $label => $list) {
            $byDecade[$label] = array_map(
                static fn ($r) => ['game' => $r['game'], 'reason' => $r['reason'], 'why' => $why($r['game']), 'feedback' => $feedback[$r['game']->getId()] ?? null],
                $list,
            );
        }

        return $this->json(['byDecade' => $byDecade]);
    }

    #[Route('/api/games/home-tonight', name: 'api_games_home_tonight', methods: ['GET'])]
    public function homeTonight(
        Request $request,
        RecommendationService $service,
    ): JsonResponse {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['easy' => [], 'popular' => []]);
        }

        $players = $request->query->getInt('players') ?: null;
        $maxTime = $request->query->getInt('maxTime') ?: null;
        $level = $request->query->getString('difficulty');
        $result = $service->recommendTonight(
            $user, $players, $maxTime,
            'library' === $request->query->getString('scope'),
            isset(RecommendationService::DIFFICULTY_BANDS[$level]) ? $level : null,
        );

        $why = $service->explainer($user);
        $feedback = $service->feedbackMap($user);
        $serialize = static fn (array $list) => array_map(static fn ($r) => ['game' => $r['game'], 'reason' => $r['reason'], 'why' => $why($r['game']), 'feedback' => $feedback[$r['game']->getId()] ?? null], $list);

        return $this->json(['easy' => $serialize($result['easy']), 'popular' => $serialize($result['popular'])]);
    }

    #[Route('/api/games/forgotten', name: 'api_games_forgotten', methods: ['GET'])]
    public function forgotten(
        Request $request,
        RecommendationService $service,
    ): JsonResponse {
        $user = $this->appUser();
        if (!$user) {
            return $this->json(['error' => 'Authentification requise.'], 401);
        }

        $results = $service->findForgottenGems($user, 'library' === $request->query->getString('scope'));

        return $this->json(array_map(static fn ($r) => [
            'game' => $r['game'],
            'reason' => $r['reason'],
        ], $results));
    }

    #[Route('/api/games/search', name: 'api_games_search', methods: ['GET'])]
    public function search(
        Request $request,
        GameRepository $repository,
        UserGameRepository $userGameRepository,
        BggApiService $bggService,
        GameEnrichmentService $enrichment,
        CacheInterface $cache,
        EntityManagerInterface $em,
        RateLimiterFactoryInterface $bggSearchFallbackLimiter,
        RecommendationService $recommendations,
    ): JsonResponse {
        $query = trim($request->query->getString('q'));
        $players = $request->query->getInt('players') ?: null;
        $maxTime = $request->query->getInt('maxTime') ?: null;
        $categories = array_values(array_filter(
            [...$request->query->all('categories'), $request->query->getString('category')],
            static fn ($c) => \is_string($c) && '' !== $c,
        ));
        $verbs = array_values(array_filter($request->query->all('verbs'), static fn ($v) => ActionVerbs::isVerb(\is_string($v) ? $v : null)));
        $page = max(1, $request->query->getInt('page', 1));
        // `local=1` : choisir un jeu dans la base (saisie semi-automatique) ne doit jamais appeler BGG.
        $localOnly = $request->query->getBoolean('local');
        // `limit` : l'autocomplétion n'affiche que quelques suggestions, inutile d'en rendre 200.
        $textLimit = min(200, max(1, $request->query->getInt('limit', 200)));

        // Utilisateur connecté (optionnel) — pour marquer les jeux possédés
        $user = $this->appUser();
        $ownedIds = $user ? $userGameRepository->getOwnedGameIds($user) : [];

        /** @param Game[] $games */
        $withOwned = static function (array $games) use ($ownedIds): array {
            return array_map(static function (Game $g) use ($ownedIds): array {
                $data = $g->jsonSerialize();
                $data['owned'] = isset($ownedIds[$g->getId()]);

                return $data;
            }, $games);
        };

        // Recherche textuelle
        if ('' !== $query) {
            $localResults = $repository->searchByName($query, $textLimit);

            // Fallback BGG si résultats insuffisants. Une même recherche n'interroge BGG qu'une
            // fois par jour (résultat vide compris) ; en cas d'échec, on retente dans 10 minutes.
            if (!$localOnly && \count($localResults) < 3 && mb_strlen($query) >= 3) {
                $imported = $cache->get(
                    'bgg_search_'.md5(mb_strtolower($query)),
                    static function (ItemInterface $item) use ($query, $repository, $bggService, $enrichment, $em, $bggSearchFallbackLimiter, $user, $request): int {
                        // Un texte nouveau coûte un appel à BGG : plafond par membre, pour que des textes uniques en boucle
                        // ne bloquent pas les processus ni ne fassent bloquer l'adresse par BGG. Refusé = résultats locaux, réessayable.
                        if (!$bggSearchFallbackLimiter->create((string) ($user?->getId() ?? $request->getClientIp()))->consume()->isAccepted()) {
                            $item->expiresAfter(600);

                            return 0;
                        }
                        $item->expiresAfter(86400);
                        try {
                            $bggIds = $bggService->searchByQuery($query);
                            $newIds = array_values(array_diff($bggIds, $repository->findExistingBggIds($bggIds)));
                            if ([] === $newIds) {
                                return 0;
                            }

                            foreach ($bggService->fetchGamesDetails(\array_slice($newIds, 0, 5)) as $gameData) {
                                $em->persist($enrichment->hydrate(new Game(), $gameData)->markDiscovered());
                            }
                            $em->flush();

                            return \count($newIds);
                        } catch (\Throwable) {
                            // BGG indisponible — on retourne les résultats locaux
                            $item->expiresAfter(600);

                            return 0;
                        }
                    },
                );

                if ($imported > 0) {
                    $localResults = $repository->searchByName($query, $textLimit);
                }
            }

            return $this->json($withOwned($localResults));
        }

        // Recherche par filtres (sans texte) : verbes d'action et catégories (univers)
        if (!empty($verbs) || !empty($categories)) {
            $games = $repository->findByVerbs($verbs, $players, $maxTime, $page, 50, $categories, $user ? $recommendations->memberProfile($user) : []);
        } else {
            $games = $repository->findByCriteria($players, $maxTime, [], [], $page);
        }

        return $this->json($withOwned($games));
    }

    #[Route('/api/games/{id}', name: 'api_game_detail', methods: ['GET'])]
    public function detail(
        int $id,
        GameRepository $repository,
        UserGameRepository $userGameRepository,
        GameEnrichmentService $enrichmentService,
        DescriptionTranslator $translator,
        AssociationGameRepository $associationGames,
        UniverseResolver $universeResolver,
        GameSummary $summary,
        RuleVideoReader $ruleVideos,
        ExplainerRepository $explainers,
        AssociationRecommendationRepository $recommendations,
        Connection $db,
        Request $request,
        RateLimiterFactoryInterface $gameEnrichmentLimiter,
    ): JsonResponse {
        $game = $repository->find($id);

        if (!$game) {
            return $this->json(['error' => 'Jeu introuvable'], 404);
        }

        $user = $this->appUser();

        // Premier enrichissement d'une fiche encore vide (un essai par jour au plus) ; le resync périodique est au cron.
        // Plafonné par membre (ou par adresse pour un visiteur) : au-delà, la fiche s'affiche telle quelle et le worker la complète.
        if ($enrichmentService->needsEnrichment($game)
            && $gameEnrichmentLimiter->create((string) ($user?->getId() ?? $request->getClientIp()))->consume()->isAccepted()) {
            $enrichmentService->enrichIfNeeded($game);
        }

        // Un membre qui ouvre la fiche d'un jeu non encore traduit le note « demandé » et reçoit l'anglais tout de
        // suite : la traduction passe par le worker (de nuit, ces jeux en premier), jamais pendant la requête, pour
        // ne pas retenir un worker FrankenPHP (2 à 4 sur un petit VPS). Un visiteur anonyme ne note rien.
        // Colonne lue et écrite en DBAL, hors de l'entité : le déploiement démarre le nouveau code avant les
        // migrations, et une colonne mappée ferait échouer toutes les requêtes Doctrine sur Game entre les deux.
        // Une seule écriture par jeu en attente (la date de la première demande est gardée).
        if (null !== $user && $translator->needsTranslation($game)) {
            $db->executeStatement(
                'UPDATE game SET description_fr_requested_at = NOW() WHERE id = ? AND description_fr_requested_at IS NULL',
                [$game->getId()],
            );
        }
        $bggUserRating = null;
        $myRating = ['rating' => null, 'source' => null];
        if ($user) {
            $state = $userGameRepository->ratingState($user, (int) $game->getId());
            $bggUserRating = $state['imported'];
            $myRating = $state;
        }
        $owned = null !== $user && isset($userGameRepository->getOwnedGameIds($user)[$game->getId()]);

        // Extensions présentes en base
        $expansions = [];
        $expansionBggIds = $game->getExpansionBggIds();
        if (!empty($expansionBggIds)) {
            $ownedGameIds = $user ? $userGameRepository->getOwnedGameIds($user) : [];
            $expansionGames = $repository->findByBggIds($expansionBggIds);

            // Les extensions absentes de la base sont importées par le cron (app:bgg:sync-new),
            // jamais pendant la requête d'un joueur.
            foreach ($expansionGames as $exp) {
                $expData = $exp->jsonSerialize();
                $expData['owned'] = isset($ownedGameIds[$exp->getId()]);
                $expansions[] = $expData;
            }

            // Trier : possédées en premier, puis par rang BGG
            usort($expansions, static function ($a, $b) {
                if ($a['owned'] !== $b['owned']) {
                    return $b['owned'] <=> $a['owned'];
                }

                return ($a['bggRank'] ?? \PHP_INT_MAX) <=> ($b['bggRank'] ?? \PHP_INT_MAX);
            });
        }

        // Jeu de base + extensions sœurs (quand le jeu consulté est lui-même une extension)
        $baseGames = [];
        $siblingExps = [];
        if ($game->isExpansion() && !empty($game->getImplementsBggIds())) {
            $ownedGameIds ??= $user ? $userGameRepository->getOwnedGameIds($user) : [];
            $baseGameEntities = $repository->findByBggIds($game->getImplementsBggIds());

            foreach ($baseGameEntities as $baseGame) {
                $baseData = $baseGame->jsonSerialize();
                $baseData['owned'] = isset($ownedGameIds[$baseGame->getId()]);
                $baseGames[] = $baseData;

                // Extensions sœurs = toutes les extensions du jeu de base, sauf le jeu courant
                $siblingBggIds = array_filter(
                    $baseGame->getExpansionBggIds(),
                    static fn ($bid) => $bid !== $game->getBggId()
                );
                if (!empty($siblingBggIds)) {
                    $siblings = $repository->findByBggIds(array_values($siblingBggIds));
                    foreach ($siblings as $sib) {
                        $sibData = $sib->jsonSerialize();
                        $sibData['owned'] = isset($ownedGameIds[$sib->getId()]);
                        $siblingExps[] = $sibData;
                    }
                }
            }

            // Trier les extensions sœurs : possédées en premier, puis alphabétique
            usort($siblingExps, static function ($a, $b) {
                if ($a['owned'] !== $b['owned']) {
                    return $b['owned'] <=> $a['owned'];
                }

                return strcmp($a['name'] ?? '', $b['name'] ?? '');
            });
        }

        // Où trouver chaque extension : chez le joueur (`owned`), à l'association ou chez un autre membre.
        $availability = $associationGames->availability(
            array_map(static fn (array $g) => (int) $g['id'], [...$expansions, ...$baseGames, ...$siblingExps]),
            $user,
        );
        $withAvailability = static fn (array $list): array => array_map(
            static fn (array $g) => $g + [
                'inAssociation' => $availability[$g['id']]['association'] ?? false,
                'withMember' => $availability[$g['id']]['member'] ?? false,
            ],
            $list,
        );
        $expansions = $withAvailability($expansions);
        $baseGames = $withAvailability($baseGames);
        $siblingExps = $withAvailability($siblingExps);

        // Recommandation des extensions : celles qu'on a déjà, puis celles qu'on peut emprunter, puis les mieux notées.
        $access = static fn (array $g): int => $g['owned'] ? 2 : (($g['inAssociation'] || $g['withMember']) ? 1 : 0);
        usort($expansions, static fn ($a, $b) => [$access($b), $b['ratingBgg'] ?? 0] <=> [$access($a), $a['ratingBgg'] ?? 0]);

        $data = $game->jsonSerialize();
        $data['description'] = $game->getDescription();
        $data['altNames'] = $game->getAltNames();
        $data['expansionBggIds'] = $game->getExpansionBggIds();
        $data['implementsBggIds'] = $game->getImplementsBggIds();
        $data['descriptionFr'] = $game->hasFreshTranslation() ? $game->getDescriptionFr() : null;
        $data['descriptionFrPending'] = $translator->needsTranslation($game);
        $data['bggUserRating'] = $bggUserRating;
        $data['myRating'] = $myRating['rating'];
        $data['myRatingSource'] = $myRating['source'];
        $platform = $userGameRepository->platformRating((int) $game->getId());
        $data['platformRating'] = $platform['average'];
        $data['platformRatingCount'] = $platform['count'];
        $data['owned'] = $owned;
        $data['expansions'] = $expansions;
        $data['baseGames'] = $baseGames;
        $data['siblingExpansions'] = $siblingExps;
        $data['universes'] = $universeResolver->forCategories($game->getCategories());
        $data['summary'] = $summary->forUser($game, $user);
        $data['associationNote'] = $game->getAssociationNote();
        // F22 : conseil de l'association, le même pour tous les membres.
        $data['associationRecommendation'] = $recommendations->forGame($game->getId(), $user);
        $data['ruleVideo'] = $ruleVideos->forGame($game->getId());
        // F18 : volontaires pour expliquer (sans l'appelant) ; `explain` n'est proposé que pour un jeu possédé.
        $data['explainers'] = null === $user ? ['names' => [], 'others' => 0] : $explainers->forGame($game->getId(), $user);
        $data['explain'] = null;
        if (null !== $user && $owned) {
            $data['explain'] = ['volunteer' => $explainers->isVolunteer($user, $game->getId()), 'displayName' => $user->getDisplayName()];
        }

        return $this->json($data);
    }

    /**
     * F15 : mot de l'asso, réservé aux animateurs (administrateurs inclus). Texte brut, jamais interprété ;
     * chaîne vide ou null = suppression. Jeu de base seulement.
     */
    #[Route('/api/games/{id<\d+>}/association-note', name: 'api_game_association_note', methods: ['PUT'])]
    #[IsGranted('ROLE_ANIMATOR')]
    public function putAssociationNote(
        int $id,
        Request $request,
        GameRepository $repository,
        EntityManagerInterface $em,
        RateLimiterFactoryInterface $associationNoteWriteLimiter,
    ): JsonResponse {
        $user = $this->appUser();
        $limit = $associationNoteWriteLimiter->create((string) $user?->getId())->consume();
        if (!$limit->isAccepted()) {
            return $this->json(
                ['error' => 'Trop de modifications en peu de temps. Réessayez dans quelques minutes.'],
                429,
                ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())],
            );
        }

        $game = $repository->find($id);
        if (null === $game) {
            return $this->json(['error' => 'Jeu introuvable'], 404);
        }
        if ($game->isExpansion()) {
            return $this->json(['error' => 'Le mot de l\'asso ne se pose que sur un jeu de base.'], 422);
        }

        $payload = json_decode($request->getContent(), true);
        $note = \is_array($payload) ? ($payload['note'] ?? null) : false;
        if (false === $note || (null !== $note && !\is_string($note))) {
            return $this->json(['error' => 'Le champ « note » doit être un texte ou null.'], 422);
        }
        $note = null === $note ? '' : trim($note);
        if (mb_strlen($note) > 280) {
            return $this->json(['error' => 'Le mot de l\'asso ne peut pas dépasser 280 caractères.'], 422);
        }

        $game->setAssociationNote('' === $note ? null : $note);
        $em->flush();

        return $this->json(['associationNote' => $game->getAssociationNote()]);
    }

    #[Route('/api/games/{id}/similar', name: 'api_game_similar', methods: ['GET'])]
    public function similar(
        int $id,
        Request $request,
        GameRepository $repository,
        RecommendationService $recommendationService,
        CacheInterface $cache,
    ): JsonResponse {
        $game = $repository->find($id);
        if (!$game) {
            return $this->json(['error' => 'Jeu introuvable'], 404);
        }

        $limit = max(1, min(10, (int) $request->query->get('limit', 10)));
        // Le résultat ne dépend que du jeu (pas du membre) : gardé 6 h ; la date de synchro dans la clé le périme dès que
        // la fiche est enrichie de nouveau.
        $key = \sprintf('similar_%d_%d_%d', $id, $limit, $game->getLastSyncedAt()?->getTimestamp() ?? 0);
        $rows = $cache->get($key, static function (ItemInterface $item) use ($recommendationService, $game, $limit): array {
            $item->expiresAfter(6 * 3600);

            return array_map(static fn (array $r): array => ['id' => $r['game']->getId(), 'similarity' => $r['similarity'], 'reason' => $r['reason']], $recommendationService->findSimilar($game, $limit));
        });
        $byId = [];
        foreach ($rows ? $repository->findBy(['id' => array_column($rows, 'id')]) : [] as $g) {
            $byId[$g->getId()] = $g;
        }
        $results = [];
        foreach ($rows as $row) {
            if (isset($byId[$row['id']])) {
                $results[] = ['game' => $byId[$row['id']], 'similarity' => $row['similarity'], 'reason' => $row['reason']];
            }
        }

        return $this->json(array_map(static fn ($r) => [
            ...$r['game']->jsonSerialize(),
            'similarity' => $r['similarity'],
            'reason' => $r['reason'],
        ], $results));
    }
}
