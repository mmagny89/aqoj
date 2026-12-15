<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215110000 extends AbstractMigration
{
    // Clé d'univers => [libellé, emoji] : miroir de App\Service\Universes (une migration ne dépend pas du code).
    private const UNIVERSES = [
        'fantastique' => ['Fantastique', '🧙'],
        'sf' => ['SF', '🚀'],
        'histoire' => ['Histoire', '🏛️'],
        'nature' => ['Nature et animaux', '🌿'],
        'horreur' => ['Horreur', '👻'],
        'crime' => ['Crime et espionnage', '🕵️'],
        'aventure' => ['Aventure et pirates', '🗺️'],
        'ville' => ['Ville et commerce', '🏙️'],
        'pop' => ['Pop culture', '🎬'],
        'abstrait' => ['Abstrait', '🧩'],
    ];

    // Catégorie BGG => univers (taxonomie-correspondance.md §2 et §3). Toute autre catégorie devient `hidden`.
    private const CATEGORIES = [
        'fantastique' => ['Fantasy', 'Mythology', 'Arabian'],
        'sf' => ['Science Fiction', 'Space Exploration'],
        'histoire' => [
            'World War I', 'World War II', 'Ancient', 'Civilization', 'American West', 'Civil War', 'Korean War',
            'American Civil War', 'Vietnam War', 'Modern Warfare', 'American Indian Wars', 'Napoleonic', 'Medieval',
            'Prehistoric', 'Renaissance', 'American Revolutionary War', 'Age of Reason', 'Post-Napoleonic', 'Pike and Shot',
            'Political', 'Religious',
        ],
        'nature' => ['Animals', 'Farming', 'Environmental'],
        'horreur' => ['Horror', 'Zombies'],
        'crime' => ['Murder / Mystery', 'Spies / Secret Agents', 'Mafia'],
        'aventure' => ['Adventure', 'Nautical', 'Exploration', 'Pirates', 'Travel'],
        'ville' => ['City Building', 'Economic', 'Industry / Manufacturing', 'Transportation', 'Trains', 'Aviation / Flight'],
        'pop' => ['Movies / TV / Radio theme', 'Comic Book / Strip', 'Music', 'Video Game Theme', 'Novel-based', 'Book'],
        'abstrait' => ['Abstract Strategy', 'Puzzle', 'Math', 'Number', 'Maze'],
    ];

    public function getDescription(): string
    {
        return 'F02 : les 82 catégories BGG sont regroupées en dix univers (ou masquées) ; les cinq anciens groupes disparaissent';
    }

    public function up(Schema $schema): void
    {
        // Sans effet sur une ligne déjà convertie : les UPDATE ne dépendent que de la catégorie BGG.
        $this->addSql("UPDATE theme_mapping SET theme_group = 'hidden', theme_label = 'Masqué', theme_emoji = ''");
        foreach (self::CATEGORIES as $group => $categories) {
            [$label, $emoji] = self::UNIVERSES[$group];
            foreach ($categories as $category) {
                $this->addSql(
                    'UPDATE theme_mapping SET theme_group = ?, theme_label = ?, theme_emoji = ? WHERE bgg_category = ?',
                    [$group, $label, $emoji, $category]
                );
            }
        }

        // Liste fermée : un univers inconnu est refusé par la base (F02-S05).
        $groups = implode(',', array_map(static fn (string $k): string => "'".$k."'", [...array_keys(self::UNIVERSES), 'hidden']));
        $this->addSql('ALTER TABLE theme_mapping DROP CONSTRAINT IF EXISTS chk_theme_mapping_group');
        $this->addSql("ALTER TABLE theme_mapping ADD CONSTRAINT chk_theme_mapping_group CHECK (theme_group IN ($groups))");
    }

    public function down(Schema $schema): void
    {
        // Les anciens groupes ne se reconstruisent pas : on retire seulement la contrainte.
        $this->addSql('ALTER TABLE theme_mapping DROP CONSTRAINT IF EXISTS chk_theme_mapping_group');
    }
}
