<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Game;
use App\Repository\GameRepository;
use Doctrine\ORM\EntityManagerInterface;

class GameEnrichmentService
{
    public function __construct(
        private readonly BggApiService $bggApi,
        private readonly EntityManagerInterface $em,
        private readonly ActionVerbResolver $verbResolver,
        private readonly GameRepository $gameRepository,
    ) {
    }

    /**
     * Premier enrichissement à la demande, pour un joueur qui ouvre la fiche d'un
     * jeu issu du CSV (ni description, ni image, ni mécaniques). Le rafraîchissement
     * périodique, lui, appartient au cron (app:bgg:enrich-pending --mode=resync).
     *
     * Un seul essai par jour et par jeu, réussi ou non : sans cela, un jeu absent
     * de BGG ou une panne rappellerait l'API à chaque consultation.
     */
    public function enrichIfNeeded(Game $game): void
    {
        if (!$this->needsEnrichment($game)) {
            return;
        }

        $game->setLastFetchAttemptAt(new \DateTimeImmutable());

        try {
            $results = $this->bggApi->fetchGamesDetails([$game->getBggId()]);
            if ([] !== $results) {
                $this->hydrate($game, $results[0]);
            }
        } catch (\Throwable) {
            // BGG indisponible : la fiche s'affiche avec ce qu'on a déjà.
        }

        $this->em->flush();
    }

    /** Vrai si l'ouverture de la fiche déclencherait un appel à BGG : fiche encore vide et pas d'essai depuis un jour. */
    public function needsEnrichment(Game $game): bool
    {
        if ('bgg_csv' !== $game->getSource() && [] !== $game->getMechanics()) {
            return false;
        }

        $lastAttempt = $game->getLastFetchAttemptAt();

        return null === $lastAttempt || $lastAttempt <= new \DateTimeImmutable('-1 day');
    }

    public function hydrate(Game $game, array $data): Game
    {
        $originalName = $data['name'];
        $nameFr = $data['nameFr'] ?? null;
        // Le nom d'affichage : FR si détecté, sinon nom original BGG
        $displayName = $nameFr ?: $originalName;

        $bggType = $data['bggType'] ?? 'boardgame';

        $game
            ->setBggId($data['bggId'])
            ->setName($displayName)
            ->setNameOriginal($originalName)
            ->setAltNames($data['altNames'] ?? $game->getAltNames())
            ->setBggType($bggType)
            ->setIsExpansion('boardgameexpansion' === $bggType)
            ->setDescription($data['description'] ?? $game->getDescription())
            ->setMinPlayers($data['minPlayers'])
            ->setMaxPlayers($data['maxPlayers'])
            ->setPlayingTime($data['playingTime'])
            ->setComplexity($data['complexity'] > 0 ? $data['complexity'] : $game->getComplexity())
            ->setCategories(!empty($data['categories']) ? $data['categories'] : $game->getCategories())
            ->setMechanics(!empty($data['mechanics']) ? $data['mechanics'] : $game->getMechanics())
            ->setImageUrl($data['imageUrl'] ?? $game->getImageUrl())
            ->setPublisherOriginal($data['publisherOriginal'] ?? $game->getPublisherOriginal())
            ->setEditionFrPublisher($data['editionFr']['publisher'] ?? $game->getEditionFrPublisher())
            ->setEditionFrYear($data['editionFr']['year'] ?? $game->getEditionFrYear())
            ->setEditionFrImageUrl($data['editionFr']['imageUrl'] ?? $game->getEditionFrImageUrl())
            ->setYearPublished($data['yearPublished'] ?? $game->getYearPublished())
            ->setRatingBgg($data['ratingBgg'] ?? $game->getRatingBgg())
            ->setBggRank($data['bggRank'] ?? $game->getBggRank())
            ->setUsersRated($data['usersRated'] ?? $game->getUsersRated())
            ->setMinAge($data['minAge'] ?? $game->getMinAge())
            ->setBestPlayers($data['bestPlayers'] ?? $game->getBestPlayers())
            ->setRecommendedPlayers($data['recommendedPlayers'] ?? $game->getRecommendedPlayers())
            ->setExpansionBggIds(!empty($data['expansionIds']) ? $data['expansionIds'] : $game->getExpansionBggIds())
            ->setImplementsBggIds($this->buildImplementsIds(
                $data['baseGameIds'] ?? [],
                $data['implementsIds'] ?? [],
                $game->getImplementsBggIds()
            ))
            ->setSource('bgg_api')
            ->setLastSyncedAt($now = new \DateTimeImmutable())
            ->setLastFetchAttemptAt($now);

        $this->recomputeFamilies($game);

        // Si c'est une extension, lier le(s) jeu(x) de base
        if ('boardgameexpansion' === $bggType && !empty($data['baseGameIds'])) {
            $this->linkToBaseGames($game, $data['baseGameIds']);
        }

        return $game;
    }

    /**
     * Met à jour les jeux de base pour qu'ils incluent l'extension dans leur expansionBggIds.
     */
    private function linkToBaseGames(Game $expansion, array $baseGameBggIds): void
    {
        foreach ($baseGameBggIds as $baseId) {
            $baseGame = $this->gameRepository->findOneBy(['bggId' => $baseId]);
            if (null === $baseGame) {
                continue;
            }
            $current = $baseGame->getExpansionBggIds();
            if (!\in_array($expansion->getBggId(), $current, true)) {
                $baseGame->setExpansionBggIds(array_keys(array_flip([...$current, $expansion->getBggId()])));
            }
        }
    }

    /**
     * Construit la liste d'IDs implements_bgg_ids en fusionnant :
     * - baseGameIds   : IDs du jeu de base (pour les extensions BGG)
     * - implementsIds : IDs de re-implémentations
     * Si les deux nouvelles sources sont vides, on conserve la valeur existante.
     */
    private function buildImplementsIds(array $baseGameIds, array $implementsIds, array $existing): array
    {
        $merged = array_values(array_unique(array_merge($baseGameIds, $implementsIds)));

        return !empty($merged) ? $merged : $existing;
    }

    /**
     * Pose verbes, attributs et familles grand public d'un jeu d'après ses données, sans rappeler l'API BGG.
     */
    public function recomputeFamilies(Game $game): void
    {
        $resolved = $this->verbResolver->classifyGame($game);
        $game
            ->setActionVerbs($resolved['verbs'])
            ->setIsSolo($resolved['solo'])
            ->setIsCampaign($resolved['campagne'])
            ->setAudienceFamilies($resolved['audience']);
    }
}
