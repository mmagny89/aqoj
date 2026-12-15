<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'F04 : les familles Engelstein deviennent 13 verbes d\'action (nullable = neutre) et deux attributs (solo, campagne)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mechanic_mapping ADD COLUMN IF NOT EXISTS action VARCHAR(30) DEFAULT NULL');
        $this->addSql('ALTER TABLE mechanic_mapping ADD COLUMN IF NOT EXISTS attribute VARCHAR(30) DEFAULT NULL');

        // Les anciennes clés Engelstein n'ont pas d'équivalent mécanique : table reprise du §4 de taxonomie-correspondance.md.
        // Une mécanique absente de cette liste (ex. Force Commitment) redevient « à classer ».
        $this->addSql('DELETE FROM mechanic_mapping');
        foreach ($this->seed() as [$mechanic, $action, $attribute]) {
            $this->addSql(
                "INSERT INTO mechanic_mapping (bgg_mechanic, engelstein_family, action, attribute) VALUES (?, '', ?, ?)",
                [$mechanic, $action, $attribute]
            );
        }

        $this->addSql('ALTER TABLE mechanic_mapping DROP COLUMN IF EXISTS engelstein_family');

        // Liste fermée : une clé hors liste est refusée par la base (F04-S05).
        $this->addSql('ALTER TABLE mechanic_mapping DROP CONSTRAINT IF EXISTS chk_mechanic_mapping_action');
        $this->addSql("ALTER TABLE mechanic_mapping ADD CONSTRAINT chk_mechanic_mapping_action CHECK (action IS NULL OR action IN ('ouvriers','paquet','moteur','territoires','cartes','encheres','tuiles','deplacement','ressources','chance','bluff','equipe','adresse'))");
        $this->addSql('ALTER TABLE mechanic_mapping DROP CONSTRAINT IF EXISTS chk_mechanic_mapping_attribute');
        $this->addSql("ALTER TABLE mechanic_mapping ADD CONSTRAINT chk_mechanic_mapping_attribute CHECK (attribute IS NULL OR attribute IN ('solo','campagne'))");
        // Un verbe ou un attribut, pas les deux.
        $this->addSql('ALTER TABLE mechanic_mapping DROP CONSTRAINT IF EXISTS chk_mechanic_mapping_exclusif');
        $this->addSql('ALTER TABLE mechanic_mapping ADD CONSTRAINT chk_mechanic_mapping_exclusif CHECK (action IS NULL OR attribute IS NULL)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mechanic_mapping DROP CONSTRAINT IF EXISTS chk_mechanic_mapping_exclusif');
        $this->addSql('ALTER TABLE mechanic_mapping DROP CONSTRAINT IF EXISTS chk_mechanic_mapping_attribute');
        $this->addSql('ALTER TABLE mechanic_mapping DROP CONSTRAINT IF EXISTS chk_mechanic_mapping_action');
        $this->addSql("ALTER TABLE mechanic_mapping ADD COLUMN IF NOT EXISTS engelstein_family VARCHAR(100) NOT NULL DEFAULT ''");
        $this->addSql('ALTER TABLE mechanic_mapping DROP COLUMN IF EXISTS attribute');
        $this->addSql('ALTER TABLE mechanic_mapping DROP COLUMN IF EXISTS action');
    }

    /** @return list<array{string, string|null, string|null}> [mécanique BGG, verbe, attribut] */
    private function seed(): array
    {
        return [
            ['Worker Placement', 'ouvriers', null],
            ['Worker Placement, Different Worker Types', 'ouvriers', null],
            ['Worker Placement with Dice Workers', 'ouvriers', null],
            ['Deck, Bag, and Pool Building', 'paquet', null],
            ['Deck Construction', 'paquet', null],
            ['Bag Building', 'paquet', null],
            ['Chaining', 'moteur', null],
            ['Tech Trees / Tech Tracks', 'moteur', null],
            ['Tableau Building', 'moteur', null],
            ['Engine Building', 'moteur', null],
            ['Combo', 'moteur', null],
            ['Tech Trees / Researching', 'moteur', null],
            ['Area Majority / Influence', 'territoires', null],
            ['Zone of Control', 'territoires', null],
            ['Area-Impulse', 'territoires', null],
            ['Static Capture', 'territoires', null],
            ['Ownership', 'territoires', null],
            ['Tug of War', 'territoires', null],
            ['King of the Hill', 'territoires', null],
            ['Kill Steal', 'territoires', null],
            ['Area Control', 'territoires', null],
            ['Hand Management', 'cartes', null],
            ['Set Collection', 'cartes', null],
            ['Open Drafting', 'cartes', null],
            ['Trick-taking', 'cartes', null],
            ['Take That', 'cartes', null],
            ['Multi-Use Cards', 'cartes', null],
            ['Closed Drafting', 'cartes', null],
            ['Move Through Deck', 'cartes', null],
            ['Command Cards', 'cartes', null],
            ['Melding and Splaying', 'cartes', null],
            ['Card Play Conflict Resolution', 'cartes', null],
            ['Ladder Climbing', 'cartes', null],
            ['Action Drafting', 'cartes', null],
            ['Drafting', 'cartes', null],
            ['Card Drafting', 'cartes', null],
            ['Auction / Bidding', 'encheres', null],
            ['I Cut, You Choose', 'encheres', null],
            ['Predictive Bid', 'encheres', null],
            ['Turn Order: Auction', 'encheres', null],
            ['Constrained Bidding', 'encheres', null],
            ['Auction: Sealed Bid', 'encheres', null],
            ['Auction: Dutch', 'encheres', null],
            ['Auction: Once Around', 'encheres', null],
            ['Auction: Multiple Lot', 'encheres', null],
            ['Auction: Fixed Placement', 'encheres', null],
            ['Auction: Turn Order Until Pass', 'encheres', null],
            ['Auction: English', 'encheres', null],
            ['Auction: English Auction', 'encheres', null],
            ['Auction: Dutch Auction', 'encheres', null],
            ['Auction: Dexterity', 'encheres', null],
            ['Bids As Wagers', 'encheres', null],
            ['Closed Economy Auction', 'encheres', null],
            ['Selection Order Bid', 'encheres', null],
            ['Auction Compensation', 'encheres', null],
            ['Negotiation', 'encheres', null],
            ['Voting', 'encheres', null],
            ['Alliances', 'encheres', null],
            ['Bribery', 'encheres', null],
            ['Prisoner\'s Dilemma', 'encheres', null],
            ['Tile Placement', 'tuiles', null],
            ['Pattern Building', 'tuiles', null],
            ['Network and Route Building', 'tuiles', null],
            ['Route/Network Building', 'tuiles', null],
            ['Enclosure', 'tuiles', null],
            ['Line Drawing', 'tuiles', null],
            ['Connections', 'tuiles', null],
            ['Grid Coverage', 'tuiles', null],
            ['Map Addition', 'tuiles', null],
            ['Map Reduction', 'tuiles', null],
            ['Crayon Rail System', 'tuiles', null],
            ['Pieces as Map', 'tuiles', null],
            ['Roll / Spin and Move', 'deplacement', null],
            ['Point to Point Movement', 'deplacement', null],
            ['Area Movement', 'deplacement', null],
            ['Grid Movement', 'deplacement', null],
            ['Pick-up and Deliver', 'deplacement', null],
            ['Measurement Movement', 'deplacement', null],
            ['Track Movement', 'deplacement', null],
            ['Line of Sight', 'deplacement', null],
            ['Movement Points', 'deplacement', null],
            ['Mancala', 'deplacement', null],
            ['Pattern Movement', 'deplacement', null],
            ['Three Dimensional Movement', 'deplacement', null],
            ['Programmed Movement', 'deplacement', null],
            ['Movement Template', 'deplacement', null],
            ['Slide / Push', 'deplacement', null],
            ['Resource to Move', 'deplacement', null],
            ['Different Dice Movement', 'deplacement', null],
            ['Moving Multiple Units', 'deplacement', null],
            ['Impulse Movement', 'deplacement', null],
            ['Relative Movement', 'deplacement', null],
            ['Trading', 'ressources', null],
            ['Commodity Speculation', 'ressources', null],
            ['Stock Holding', 'ressources', null],
            ['Income', 'ressources', null],
            ['Contracts', 'ressources', null],
            ['Market', 'ressources', null],
            ['Investment', 'ressources', null],
            ['Victory Points as a Resource', 'ressources', null],
            ['Delayed Purchase', 'ressources', null],
            ['Increase Value of Unchosen Resources', 'ressources', null],
            ['Resource Queue', 'ressources', null],
            ['Loans', 'ressources', null],
            ['Automatic Resource Growth', 'ressources', null],
            ['Resource Management', 'ressources', null],
            ['Dice Rolling', 'chance', null],
            ['Push Your Luck', 'chance', null],
            ['Re-rolling and Locking', 'chance', null],
            ['Random Production', 'chance', null],
            ['Chit-Pull System', 'chance', null],
            ['Critical Hits and Failures', 'chance', null],
            ['Die Icon Resolution', 'chance', null],
            ['Stat Check Resolution', 'chance', null],
            ['Rock-Paper-Scissors', 'chance', null],
            ['Bingo', 'chance', null],
            ['Hot Potato', 'chance', null],
            ['Cube Tower', 'chance', null],
            ['Ratio / Combat Results Table', 'chance', null],
            ['Bias', 'chance', null],
            ['Betting and Bluffing', 'bluff', null],
            ['Deduction', 'bluff', null],
            ['Induction', 'bluff', null],
            ['Hidden Roles', 'bluff', null],
            ['Roles with Asymmetric Information', 'bluff', null],
            ['Hidden Movement', 'bluff', null],
            ['Secret Unit Deployment', 'bluff', null],
            ['Hidden Victory Points', 'bluff', null],
            ['Traitor Game', 'bluff', null],
            ['Targeted Clues', 'bluff', null],
            ['Questions and Answers', 'bluff', null],
            ['Cooperative Game', 'equipe', null],
            ['Team-Based Game', 'equipe', null],
            ['Communication Limits', 'equipe', null],
            ['Action / Dexterity', 'adresse', null],
            ['Flicking', 'adresse', null],
            ['Stacking and Balancing', 'adresse', null],
            ['Physical Removal', 'adresse', null],
            ['Real-Time', 'adresse', null],
            ['Speed Matching', 'adresse', null],
            ['Action Timer', 'adresse', null],
            ['Elapsed Real Time Ending', 'adresse', null],
            ['Memory', 'adresse', null],
            ['Pattern Recognition', 'adresse', null],
            ['Matching', 'adresse', null],
            ['Spelling', 'adresse', null],
            ['Solo / Solitaire Game', null, 'solo'],
            ['Solitaire Game', null, 'solo'],
            ['Automa', null, 'solo'],
            ['Legacy Game', null, 'campagne'],
            ['Scenario / Mission / Campaign Game', null, 'campagne'],
            ['Campaign / Battle Card Driven', null, 'campagne'],
            ['Narrative Choice / Paragraph', null, 'campagne'],
            ['Choose a Side', null, 'campagne'],
            ['Simulation', null, null],
            ['Variable Player Powers', null, null],
            ['Action Points', null, null],
            ['Variable Phase Order', null, null],
            ['Events', null, null],
            ['Action Queue', null, null],
            ['Action / Event', null, null],
            ['Sudden Death Ending', null, null],
            ['Finale Ending', null, null],
            ['Lose a Turn', null, null],
            ['Action Retrieval', null, null],
            ['Follow', null, null],
            ['Advantage Token', null, null],
            ['Passed Action Token', null, null],
            ['Minimap Resolution', null, null],
            ['Combat', null, null],
            ['Rondel', null, null],
            ['Race', null, null],
            ['End Game Bonuses', null, null],
            ['Score-and-Reset Game', null, null],
            ['Highest-Lowest Scoring', null, null],
            ['Tags', null, null],
            ['Catch the Leader', null, null],
            ['Single Loser Game', null, null],
            ['Variable Set-up', null, null],
            ['Hexagon Grid', null, null],
            ['Square Grid', null, null],
            ['Modular Board', null, null],
            ['Multiple Maps', null, null],
            ['Layering', null, null],
            ['Neighbor Scope', null, null],
            ['Map Deformation', null, null],
            ['Paper-and-Pencil', null, null],
            ['Simultaneous Action Selection', null, null],
            ['Player Elimination', null, null],
            ['Player Judge', null, null],
            ['Semi-Cooperative Game', null, null],
            ['Once-Per-Game Abilities', null, null],
            ['Interrupts', null, null],
            ['Storytelling', null, null],
            ['Role Playing', null, null],
            ['Roleplaying', null, null],
            ['Acting', null, null],
            ['Singing', null, null],
            ['Mime', null, null],
            ['Drawing', null, null],
            ['Ordering', null, null],
            ['Single Play', null, null],
            ['Order Counters', null, null],
            ['Lane Battler', null, null],
            ['Expiring Actions', null, null],
            ['Turn Order: Claim Action', null, null],
            ['Turn Order: Pass Order', null, null],
            ['Turn Order: Progressive', null, null],
            ['Turn Order: Random', null, null],
            ['Turn Order: Role Order', null, null],
            ['Turn Order: Stat-Based', null, null],
            ['Turn Order: Time Track', null, null],
        ];
    }
}
