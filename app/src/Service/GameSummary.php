<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Game;
use App\Entity\User;
use App\Repository\GameRepository;

/**
 * Résumé « en 30 secondes » d'une fiche (F14) : un gabarit PHP en français, calculé à la lecture à partir des colonnes
 * de `Game`. Ni IA ni appel externe ; rien n'est stocké. Seule la phrase finale dépend du membre.
 */
final class GameSummary
{
    /** Verbe d'action => groupe verbal après « On y … » (les libellés de `ActionVerbs` sont à l'infinitif). */
    private const CLAUSES = [
        'ouvriers' => 'place ses ouvriers',
        'paquet' => 'construit son paquet',
        'moteur' => 'construit un moteur',
        'territoires' => 'dispute des territoires',
        'cartes' => 'joue ses cartes',
        'encheres' => 'enchérit et négocie',
        'tuiles' => 'pose des tuiles',
        'deplacement' => 'déplace ses pions',
        'ressources' => 'gère ses ressources',
        'chance' => 'lance les dés et tente sa chance',
        'bluff' => 'bluffe et déduit',
        'equipe' => 'joue ensemble',
        'adresse' => 'teste son adresse et sa mémoire',
    ];

    public function __construct(
        private readonly RecommendationService $recommendations,
        private readonly GameRepository $games,
    )
    {
    }

    /**
     * @return array{text: string, similarTo: ?array{id: int, name: string}}|null null = rien à dire, le bloc n'est pas rendu
     */
    public function forUser(Game $game, ?User $user): ?array
    {
        // Sur la fiche, joueurs, durée, âge et niveau sont déjà dans les faits clés : le résumé ne les répète pas.
        $text = self::text($game, withFacts: false);
        if ('' === $text) {
            return null;
        }

        $similar = $this->similarTo($game, $user);
        if (null !== $similar) {
            $text .= ' Ça plaira si vous avez aimé '.$similar['name'].'.';
        }

        return ['text' => $text, 'similarTo' => $similar];
    }

    /** Le résumé commun à tous les membres, sans la phrase finale. Chaîne vide si aucune donnée exploitable. */
    public static function text(Game $game, bool $withFacts = true): string
    {
        $parts = [];

        $families = \array_slice(array_values(array_filter(
            array_map(static fn (string $key): ?string => AudienceFamilies::LABELS[$key] ?? null, $game->getAudienceFamilies()),
        )), 0, AudienceFamilies::MAX);
        if ([] !== $families) {
            $parts[] = implode(', ', $families).'.';
        }

        $players = $withFacts ? self::players($game) : null;
        if (null !== $players) {
            $parts[] = $players.'.';
        }

        if ($withFacts && $game->getPlayingTime() > 0) {
            $parts[] = self::duration($game->getPlayingTime()).'.';
        }

        if ($withFacts && null !== $game->getMinAge() && $game->getMinAge() > 0) {
            $parts[] = 'Dès '.$game->getMinAge().' ans.';
        }

        $level = $withFacts ? self::level($game->getComplexity()) : null;
        if (null !== $level) {
            $parts[] = 'Niveau '.$level.'.';
        }

        $clauses = [];
        $keys = [];
        foreach (ActionVerbs::summary($game->getActionVerbs()) as $label) {
            $key = array_search($label, ActionVerbs::LABELS, true);
            if (\is_string($key) && isset(self::CLAUSES[$key])) {
                $keys[] = $key;
            }
        }
        // « bluff » regroupe déduction et information cachée : dans un jeu d'équipe, personne n'y bluffe (Behind).
        $cooperative = \in_array('equipe', $keys, true) || \in_array('cooperatif', $game->getAudienceFamilies(), true);
        foreach ($keys as $key) {
            $clauses[] = 'bluff' === $key && $cooperative ? 'déduit' : self::CLAUSES[$key];
        }
        if ([] !== $clauses) {
            $parts[] = 'On y '.implode(' et on ', $clauses).'.';
        }

        return implode(' ', $parts);
    }

    /** Facile jusqu'à 2 inclus, Intermédiaire jusqu'à 3 inclus, Expert au-delà ; 0 = non évalué. */
    public static function level(float $complexity): ?string
    {
        return match (true) {
            $complexity <= 0 => null,
            $complexity <= 2 => 'Facile',
            $complexity <= 3 => 'Intermédiaire',
            default => 'Expert',
        };
    }

    private static function players(Game $game): ?string
    {
        $min = $game->getMinPlayers();
        $max = $game->getMaxPlayers();
        if ($max < 1) {
            return null;
        }
        // 1/1 est la valeur par défaut d'une fiche jamais enrichie : sans durée ni sondage, c'est une donnée absente, pas un jeu solo.
        if (1 === $min && 1 === $max && $game->getPlayingTime() <= 0 && [] === ($game->getBestPlayers() ?? [])) {
            return null;
        }

        $range = $min >= $max || $min < 1
            ? $max.(1 === $max ? ' joueur' : ' joueurs')
            : $min.' à '.$max.' joueurs';

        $best = array_values(array_filter($game->getBestPlayers() ?? [], static fn ($n): bool => \is_int($n) && $n > 0));
        if ([] === $best) {
            return $range;
        }
        $last = array_pop($best);
        $ideal = [] === $best ? (string) $last : implode(', ', $best).' ou '.$last;

        return $range.' (idéal à '.$ideal.')';
    }

    private static function duration(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes.' min';
        }
        $rest = $minutes % 60;

        return intdiv($minutes, 60).' h'.(0 === $rest ? '' : ' '.str_pad((string) $rest, 2, '0', \STR_PAD_LEFT));
    }

    private function shareTheme(Game $game, ?Game $other): bool
    {
        if (null === $other) {
            return false;
        }
        foreach (['getActionVerbs', 'getAudienceFamilies', 'getCategories', 'getMechanics'] as $getter) {
            if ([] !== array_intersect($game->$getter(), $other->$getter())) {
                return true;
            }
        }

        return false;
    }

    /**
     * Le jeu aimé du membre le plus proche (même mesure et même seuil que « parce que vous avez aimé… »), sinon le
     * voisin le mieux classé BGG, sinon rien.
     *
     * @return array{id: int, name: string}|null
     */
    private function similarTo(Game $game, ?User $user): ?array
    {
        if (null !== $user) {
            $liked = ($this->recommendations->explainer($user))($game)['liked'] ?? null;
            // Une similarité de 25 s'atteint par la seule proximité des chiffres (complexité, joueurs, durée) : sans verbe,
            // famille, catégorie ni mécanique en commun, la phrase serait fausse (Behind → Welcome to your perfect Home).
            if (null !== $liked && $this->shareTheme($game, $this->games->find($liked['id']))) {
                return $liked;
            }
        }

        $known = null;
        foreach ($this->recommendations->findSimilar($game, 10) as $neighbour) {
            $rank = $neighbour['game']->getBggRank();
            if (null !== $rank && (null === $known || $rank < $known['rank'])) {
                $known = ['rank' => $rank, 'id' => (int) $neighbour['game']->getId(), 'name' => $neighbour['game']->getName()];
            }
        }

        return null === $known ? null : ['id' => $known['id'], 'name' => $known['name']];
    }
}
