# Table de correspondance — taxonomie

Statut : **validée le 2026-12-15 (modèle Engelstein supprimé)** · Source des chiffres : base de dev du 2026-12-15, jeux de base (`is_expansion = false`).

Légende : **→ X** : devient X · **signal** : sert au calcul d'une famille grand public, n'est plus affiché · **neutre** : ne porte aucun sens pour le joueur, ignoré · **masqué** : plus affiché ni filtrable (la donnée reste).

## 1. Les 8 familles grand public (calculées)

Une famille se calcule à partir des données ; un jeu peut en porter plusieurs (3 affichées au plus, dans l'ordre ci-dessous ; à trancher n°2). Une donnée absente ne déclenche pas la règle et n'exclut pas le jeu.

| # | Famille | Règle proposée (OU entre les lignes) |
|---|---|---|
| 1 | **Enfants** | catégorie *Children's Game* (7 338 jeux) · âge minimum 1 à 6 ans |
| 2 | **Coopératif** | mécanique *Cooperative Game* (1 275 jeux) · *Semi-Cooperative Game* (à trancher n°3) |
| 3 | **Duo** | max. joueurs = 2 · sondage `best_players` = [2] |
| 4 | **Enquête** | catégorie *Murder / Mystery* ou *Deduction* · mécanique *Targeted Clues* |
| 5 | **Ambiance** | catégorie *Party Game*, *Humor*, *Trivia*, *Word Game*, *Bluffing*, *Action / Dexterity* · mécaniques *Mime*, *Singing*, *Communication Limits* |
| 6 | **Rapide** | durée de 1 à 30 min (16 364 jeux) |
| 7 | **Familial** | complexité de 1 à 2,5 ET pas Enfants ET âge minimum ≤ 12 ET durée ≤ 90 min |
| 8 | **Stratégie** | complexité ≥ 3 (471 jeux ≥ 3,5) · catégorie *Wargame* ou *Abstract Strategy* · verbe d'action parmi : placer ses ouvriers, construire son paquet, construire un moteur, se disputer des territoires |

Un jeu sans aucune famille calculable (non enrichi) reste affiché sans famille, avec la mention « à classer » côté admin seulement, jamais côté joueur.

## 2. Les 10 univers (regroupement de catégories BGG)

| Univers | Catégories BGG regroupées |
|---|---|
| Fantastique | Fantasy (2 208), Mythology, Arabian |
| SF | Science Fiction (1 802), Space Exploration |
| Histoire | tout le groupe « historical » (19 : Medieval, Ancient, WWI, WWII, Napoleonic, Renaissance, Prehistoric, Civilization, Modern Warfare, American West, American Civil War, Civil War, Post-Napoleonic, Age of Reason, Pike and Shot, American Revolutionary War, Vietnam War, American Indian Wars, Korean War) · Political · Religious |
| Nature et animaux | Animals (3 262), Farming, Environmental |
| Horreur | Horror, Zombies |
| Crime et espionnage | Murder / Mystery, Spies / Secret Agents, Mafia |
| Aventure et pirates | Adventure, Nautical, Exploration, Pirates, Travel |
| Ville et commerce | City Building, Economic (2 870), Industry / Manufacturing, Transportation, Trains, Aviation / Flight |
| Pop culture | Movies / TV / Radio theme (2 916), Comic Book / Strip, Music, Video Game Theme, Novel-based, Book |
| Abstrait | Abstract Strategy (3 969), Puzzle, Math, Number, Maze |

## 3. Correspondance étiquette par étiquette (82 catégories)

### Groupe « universe » (14)
| Étiquette actuelle | Devient |
|---|---|
| Fantastique | → Fantastique |
| Science-fiction | → SF |
| Aventure | → Aventure et pirates |
| Nautique / Mer | → Aventure et pirates |
| Exploration | → Aventure et pirates |
| Horreur | → Horreur |
| Crime & mystère | → Crime et espionnage · signal famille Enquête |
| Exploration spatiale | → SF |
| Pirates | → Aventure et pirates |
| Mythologie | → Fantastique |
| Espionnage | → Crime et espionnage |
| Zombies | → Horreur |
| Crime organisé | → Crime et espionnage |
| Orient / Mille et une nuits | → Fantastique |

### Groupe « historical » (19) — tous → Histoire
2ème Guerre mondiale, Médiéval, Antiquité, Guerre moderne, Far West, Guerres napoléoniennes, Guerre de Sécession, 1ère Guerre mondiale, Civilisations, XIXe siècle, Renaissance, Préhistoire, Guerre civile, Siècle des Lumières, XVIe siècle, Révolution américaine, Guerre du Vietnam, Guerres indiennes, Guerre de Corée.
Les périodes fines disparaissent de l'affichage (19 étiquettes → 1) ; les catégories BGG restent en base pour une recherche par texte.

### Groupe « society » (17)
| Étiquette actuelle | Devient |
|---|---|
| Éducatif | masqué (signal : âge minimum pour Enfants) |
| Économie | → Ville et commerce |
| Sports | masqué (à trancher n°5) |
| Voyage | → Aventure et pirates |
| Adapté d'un roman, Adapté d'un livre | → Pop culture |
| Politique, Religion | → Histoire |
| Transport, Aviation, Trains, Industrie, Construction urbaine | → Ville et commerce |
| Environnement, Agriculture | → Nature et animaux |
| Adultes | masqué (filtre d'âge existant suffit) |
| Médecine / Santé | masqué |

### Groupe « culture » (6)
| Étiquette actuelle | Devient |
|---|---|
| Animaux | → Nature et animaux |
| Cinéma / TV, Comics / BD, Musique, Jeu vidéo | → Pop culture |
| Humour | signal famille Ambiance |

### Groupe « game_type » (26)
| Étiquette actuelle | Devient |
|---|---|
| Jeu enfants | signal famille Enfants |
| Party game, Quiz / Culture générale, Jeu de mots, Bluff, Adresse / Dextérité | signal famille Ambiance (Adresse : doublon avec le verbe d'adresse, supprimé de l'affichage) |
| Déduction | signal famille Enquête |
| Wargame | signal famille Stratégie |
| Stratégie abstraite, Puzzle / Réflexion, Mathématiques, Chiffres, Labyrinthe | → Abstrait (Stratégie abstraite : aussi signal Stratégie) |
| Temps réel | masqué (doublon : la mécanique *Real-Time* donne le verbe « adresse, mémoire, rapidité ») |
| Contrôle de territoire | masqué (doublon : la mécanique *Area Control* donne le verbe « territoires ») |
| Jeu de cartes, Dés, Figurines, Combat, Course, Négociation, Mémoire | masqué : formats et mécaniques, déjà couverts par les mécaniques BGG |
| Print & Play, Électronique / App, Cartes à collectionner, Système de jeu | masqué : hors sujet pour un joueur d'asso |

Bilan : **82 catégories + 18 familles Engelstein = 100 étiquettes** → **8 familles + 10 univers = 18 étiquettes visibles**, plus **13 verbes d'action** (§4) en filtres avancés repliés.

## 4. Les 13 verbes d'action (remplacent les 18 familles Engelstein)

Une seule table admin : chaque mécanique BGG brute reçoit **un** verbe, ou aucun (neutre). Un jeu porte les verbes de ses mécaniques, triés par nombre de mécaniques ; le résumé en prend deux au plus. Les 6 verbes **structurants** (ouvriers, paquet, moteur, territoires, cartes, enchères) pèsent 3 dans la similarité, comme les 6 « moteurs » actuels. Chiffres : nombre de jeux de base portant la mécanique.

| Verbe (clé) | Mécaniques BGG rattachées |
|---|---|
| **placer ses ouvriers** (`ouvriers`) ★ | Worker Placement (284), Worker Placement, Different Worker Types, Worker Placement with Dice Workers |
| **construire son paquet** (`paquet`) ★ | Deck, Bag, and Pool Building (269), Deck Construction, Bag Building |
| **construire un moteur** (`moteur`) ★ | Chaining, Tech Trees / Tech Tracks, Tableau Building, Engine Building, Combo, Tech Trees / Researching |
| **se disputer des territoires** (`territoires`) ★ | Area Majority / Influence (882), Zone of Control, Area-Impulse, Static Capture, Ownership, Tug of War, King of the Hill, Kill Steal, Area Control |
| **jouer ses cartes** (`cartes`) ★ | Hand Management (3 102), Set Collection (4 467), Open Drafting (2 302), Trick-taking (575), Take That (340), Multi-Use Cards, Closed Drafting, Move Through Deck, Command Cards, Melding and Splaying, Card Play Conflict Resolution, Ladder Climbing, Action Drafting, Drafting, Card Drafting |
| **enchérir et négocier** (`encheres`) ★ | Auction / Bidding (1 548), I Cut You Choose, Predictive Bid, Turn Order: Auction, Constrained Bidding, Auction: Sealed Bid / Dutch / Once Around / Multiple Lot / Fixed Placement / Turn Order Until Pass / English / English Auction / Dutch Auction / Dexterity, Bids As Wagers, Closed Economy Auction, Selection Order Bid, Auction Compensation, Negotiation, Voting (406), Alliances, Bribery, Prisoner's Dilemma |
| **poser des tuiles** (`tuiles`) | Tile Placement (1 871), Pattern Building (1 157), Network and Route Building, Route/Network Building, Enclosure, Line Drawing, Connections, Grid Coverage, Map Addition, Map Reduction, Crayon Rail System, Pieces as Map |
| **déplacer ses pions** (`deplacement`) | Roll / Spin and Move (8 732), Point to Point Movement, Area Movement, Grid Movement, Pick-up and Deliver, Measurement Movement, Track Movement, Line of Sight, Movement Points, Mancala, Pattern Movement, Three Dimensional Movement, Programmed Movement, Movement Template, Slide / Push, Resource to Move, Different Dice Movement, Moving Multiple Units, Impulse Movement, Relative Movement |
| **gérer ses ressources** (`ressources`) | Trading (1 659), Commodity Speculation, Stock Holding, Income, Contracts, Market, Investment, Victory Points as a Resource, Delayed Purchase, Increase Value of Unchosen Resources, Resource Queue, Loans, Automatic Resource Growth, Resource Management |
| **lancer les dés et tenter sa chance** (`chance`) | Dice Rolling (7 976), Push Your Luck (444), Re-rolling and Locking, Random Production, Chit-Pull System, Critical Hits and Failures, Die Icon Resolution, Stat Check Resolution, Rock-Paper-Scissors, Bingo, Hot Potato, Cube Tower, Ratio / Combat Results Table, Bias |
| **bluffer et déduire** (`bluff`) | Betting and Bluffing (830), Deduction (205), Induction, Hidden Roles, Roles with Asymmetric Information, Hidden Movement, Secret Unit Deployment, Hidden Victory Points, Traitor Game, Targeted Clues, Questions and Answers |
| **jouer ensemble** (`equipe`) | Cooperative Game (1 246), Team-Based Game (852), Communication Limits |
| **adresse, mémoire et rapidité** (`adresse`) | Action / Dexterity, Flicking, Stacking and Balancing, Physical Removal, Real-Time, Speed Matching, Action Timer, Elapsed Real Time Ending, Memory (1 888), Pattern Recognition (1 147), Matching, Spelling |

★ = verbe structurant (poids 3 dans la similarité).

**Attributs de la fiche** (ni verbe ni famille) : `solo` ← Solo / Solitaire Game, Solitaire Game, Automa · `campagne` ← Legacy Game, Scenario / Mission / Campaign Game, Campaign / Battle Card Driven, Narrative Choice / Paragraph, Choose a Side.

**Neutres** (aucun verbe, ignorées) : Simulation, Variable Player Powers, Action Points, Variable Phase Order, Events, Action Queue, Action / Event, Turn Order: * (toutes), Sudden Death Ending, Finale Ending, Lose a Turn, Action Retrieval, Follow, Advantage Token, Passed Action Token, Minimap Resolution, Combat, Rondel, Race, End Game Bonuses, Score-and-Reset Game, Highest-Lowest Scoring, Tags, Catch the Leader, Single Loser Game, Variable Set-up, Hexagon Grid, Square Grid, Modular Board, Multiple Maps, Layering, Neighbor Scope, Map Deformation, Paper-and-Pencil, Simultaneous Action Selection, Player Elimination, Player Judge, Semi-Cooperative Game, Once-Per-Game Abilities, Interrupts, Storytelling, Role Playing, Roleplaying, Acting, Singing, Mime, Drawing, Ordering, Single Play, Order Counters, Lane Battler, Expiring Actions.

**Mécanique BGG inconnue** (nouvelle ou absente de la table) : neutre, et signalée dans l'admin « à classer ». Aujourd'hui 9 mécaniques présentes en base n'ont aucune ligne de correspondance (Questions and Answers, Ordering, Single Play, Turn Order: Role Order, Order Counters, Prisoner's Dilemma, Auction: English, Lane Battler, Expiring Actions) : classées ci-dessus.

Disparaissent : `scoring` (trop courant), `solo` et `legacy` comme familles (devenus attributs), `resolution` et `uncertainty` (éclatées entre `chance`, `bluff` et neutres), `card_play` et `hand_management` (fusionnés dans `cartes`), `dexterity` et `real_time` (fusionnés dans `adresse`), `cooperation` (réduite à `equipe`), `spatial_placement` (réduite à `tuiles`), `resource_management` (devient `ressources`).

## 5. Décisions (Mylène, 2026-12-15)
Validés : 1 seuils, 2 trois familles au plus, 3 semi-coopératif non compté Coopératif, 4 univers renommé **Crime et espionnage** (l'univers « Enquête et crime » du TODO s’appelle Crime et espionnage), 5 Sports masqué, 7 règles des familles en code et correspondances éditables en admin.
Point 6 (goûts déjà déclarés) : sans objet, pas de production : les goûts existants sont remis à zéro à la bascule.
Ajouté : Engelstein supprimé, remplacé par les 13 verbes (§4), qu'on reclasse depuis la donnée BGG brute.

## 6. Reste à relire
- Le rattachement des mécaniques du §4, surtout `Roll / Spin and Move` (8 732 jeux, rangé dans déplacer), `Voting` et `Trading`.
- Poids de la similarité après bascule : recalage sur 10 jeux connus reporté, les poids actuels restent (F06).
