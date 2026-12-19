# Journal des modifications

Format inspiré de [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/).
Le projet suit le [versionnage sémantique](https://semver.org/lang/fr/) : tant
que la version majeure vaut `0`, l'API et le schéma de base de données peuvent
changer d'une version mineure à l'autre.

Ce journal dit **ce qui a changé pour qui utilise le site**. La section d'une
version devient le texte de sa release GitHub.

## [Non publié]

### Ajouté
- **Visites guidées** : une courte visite par page (accueil, À quoi on joue ?, Explorer, ludothèque, parties, scanner, compte…), proposée la première fois qu'on ouvre la page (« Lancer la visite », « Plus tard », « Non merci »), et relançable depuis la page d'aide.

### Modifié
- Le nom du site s'écrit partout « À quoi on joue ? » (accent et point d'interrogation).

### Ajouté
- **Anti-robot** : la connexion, l'inscription et « mot de passe oublié » demandent une petite preuve de travail ALTCHA, résolue par le navigateur sans service tiers ni suivi (refus : « captcha_failed »). **À la mise en service** : poser `ALTCHA_HMAC_SECRET` (`openssl rand -hex 32`) dans `.env.<env>.local` ; vide en production, tout est refusé. Pas de migration.
- « À emmener » : une page, sous « Ma ludothèque », liste les jeux de votre ludothèque que d'autres membres aimeraient jouer, avec leurs noms (20 au plus, puis « et N autres ») ; seuls comptent les membres qui ont accepté de montrer leurs envies et dont l'accès est actif, jamais vous-même. Le réglage du partage y figure aussi.
- Partage de mes envies : un réglage en tête de « Mes envies de jeu » permet de montrer ses envies aux autres membres sous un nom de son choix (décoché par défaut, retrait en un clic, les envies restent intactes). Le partage figure dans l'export des données et la politique de confidentialité le décrit.
- Notes des jeux : un membre note un jeu de 1 à 10, par demi-point, même sans le posséder ; sa note passe avant celle importée, la supprimer rend la note importée, et un jeu bien noté fait monter ses familles dans les goûts. La note figure dans l'export des données. En déclarant une partie, depuis la fiche d'un jeu ou « Mes parties », on peut noter le jeu s'il ne l'est pas encore (question « Note du jeu », distincte de « Votre avis sur la partie »).
- Fiche d'un jeu : le bloc « Ma note » se règle en dix étoiles sur deux rangées de cinq, demi-points compris (un deuxième toucher sur l'étoile choisie passe au demi-point), au clavier aussi ; la note est enregistrée aussitôt, « Supprimer ma note » la retire et fait revenir la note importée. Une note saisie sur un jeu déjà joué coche de même « j'ai joué, et j'aime » ou « déjà joué, bof ».

### Retiré
- Le numéro d'adhérent saisi à la main (non vérifié) disparaît du profil : seul le numéro vérifié auprès de l'association est conservé et affiché (menu du compte, liste d'administration).

### Ajouté

- **Scanner mes boîtes** (« Construire ma ludothèque ») : on lit ses boîtes l'une après l'autre sans refermer la caméra et on touche « Je l'ai »
  sur chacune ; rien n'est ajouté sans ce geste. Un jeu déjà possédé est signalé, une boîte inconnue peut être identifiée sur place.
- **Scanner une boîte** (`/scanner`) : la caméra ou la saisie des chiffres ouvre la fiche du jeu ; pour une boîte inconnue, on choisit le jeu, ce qui
  le propose à la modération. Pas de migration. Ajoute la dépendance `barcode-detector` ; la CSP gagne `'wasm-unsafe-eval'` et la
  `Permissions-Policy` ouvre la caméra au seul site (image à reconstruire).

- **Modération des codes-barres** : un onglet « Codes-barres » de l'administration valide ou refuse les codes proposés, et corrige ou retire un lien
  déjà validé. Pas de migration.

- **Codes-barres des boîtes** : l'import MyLudo (membres et association) retient les codes de la colonne `EAN` avec les jeux confirmés, en vue du
  scan. Migration `Version20261226100000`.

- **Revérification des adhésions** : chaque nuit, l'association est interrogée (par le seul numéro d'adhérent) pour les adhésions échues ou proches de
  l'échéance. Renouvelée, la date de fin est repoussée sans rien faire ; non renouvelée 7 jours après la fin de saison, le compte passe en
  « adhésion expirée » : accès fermé avec le message « Votre adhésion n'est plus à jour », mais données, ludothèque et goûts conservés, et accès rendu
  par le rattachement d'une adhésion à jour (`/compte/adhesion`). Les comptes VIP, administrateurs et dispensés ne sont jamais touchés. Après un
  déploiement : `docker compose restart worker` ; migration `Version20261217100000`.

- **Inscription réservée aux adhérents** : on s'inscrit avec son numéro d'adhérent et l'e-mail de son adhésion, vérifiés auprès du site de
  l'association (seuls le numéro et la date de fin de saison sont gardés, jamais l'e-mail d'adhésion). Le code d'invitation reste la seconde voie,
  avec une case « dispense d'adhésion » pour l'administration. Les comptes existants sans adhésion sont invités à la rattacher
  (`/compte/adhesion`) avant de continuer ; rien n'est supprimé. Nouvelles variables `REGISTRATION_MODE` (remplace `REGISTRATION_REQUIRES_CODE`),
  `EDJ_URL` et `AQOJ_PARTAGE_SECRET`, à poser dans chaque environnement ; migration `Version20261216100000`.

- **Construire ma ludothèque** : une page de jeux à cocher (« Je l'ai ») avec compteur et recherche pour ajouter plusieurs jeux à la suite,
  proposée depuis une ludothèque vide, l'import et Mon compte. Les jeux de l'association passent d'abord, puis les plus possédés par les membres
  (le nombre n'est montré qu'à partir de 3 membres, jamais leurs noms). Aucun appel à BoardGameGeek.

### Modifié

- **Un vocabulaire courant à la place d'une centaine d'étiquettes** : le joueur ne voit plus que **8 genres** (Enfants, Coopératif, Duo,
  Enquête, Ambiance, Rapide, Familial, Stratégie, trois au plus par jeu) et **10 univers** (Fantastique, SF, Histoire, Nature et animaux,
  Horreur, Crime et espionnage, Aventure et pirates, Ville et commerce, Pop culture, Abstrait). Les périodes historiques (Guerre de Corée…) disparaissent.
- **Filtres avancés repliés** : treize façons de jouer (« placer ses ouvriers », « construire son paquet », « bluffer et déduire »…), accessibles
  au clavier, remplacent le vocabulaire de spécialiste. Le filtre par univers d'Explorer cherche désormais dans tout le catalogue.
- **Fiche d'un jeu** : genres, univers, étiquettes « Jouable en solo » et « Campagne », mécaniques BGG précises repliées.
- **Recommandations et similarité** : calculées sur les façons de jouer ; le score de similarité compte façons de jouer 30 %, catégories 20 %,
  mécaniques BGG 15 %, complexité 15 %, joueurs 10 %, durée 10 %.
- **Goûts** : le questionnaire propose les huit genres (six au plus). **Les goûts déjà déclarés sont remis à zéro** : à redéclarer dans Mon compte.
- **Administration** : les mécaniques BGG se rattachent à un verbe d'action, un attribut ou restent neutres ; les catégories à un univers.
- API : `catalogue:read` ne publie plus `mechanicFamilies`, `detectedEngines` ni `primaryEngine` ; la fiche d'un jeu ne rend plus
  `mechanicsByFamily` ni `primaryFamilies`. La recherche accepte `verbs[]` et `categories[]`.

## [0.2.0] - 2026-11-21

### Ajouté

- **Filtres de contexte dans « À quoi on joue ? »** : « qu'est-ce qu'on joue maintenant, avec ces gens et ce temps ? ». Des scénarios en
  un clic (« 4 joueurs · 1 h · léger », « En famille », « Coopératif à 4 »…) et « déjà joué / jamais joué » en haut de la liste ; dans la barre
  latérale, le nombre de joueurs et la durée en jauges, la difficulté (léger, moyen, costaud), le mode (coopératif ou compétitif)
  et l'âge du plus jeune joueur. Le nombre de joueurs distingue **jouable**, **conseillé** et **idéal**, d'après le vote de la communauté
  BoardGameGeek. Les filtres sont dans l'adresse, donc partageables. Un jeu sans donnée (durée, difficulté, âge, vote) reste affiché,
  étiqueté « inconnu » ; la carte dit « Idéal à 4 » ou « Conseillé à 4 ». Le vote de la communauté est récupéré au fil des
  rafraîchissements nocturnes : les premiers jours, beaucoup de jeux n'ont pas encore de nombre idéal.
- **Retours sur les propositions** : quatre boutons en icônes sur les cartes (« Pas intéressé », « Déjà joué, bof », « J'aimerais jouer »,
  « J'ai joué, et j'aime »), annulables pendant 8 secondes. Les jeux écartés disparaissent des propositions ; un jeu déjà joué
  et bien noté coche tout seul « J'ai joué, et j'aime », sans jamais écraser un choix du joueur.
- **« Pourquoi ce jeu ? »** : un lien discret sur chaque proposition explique le choix (les jeux aimés et les mécaniques proches).
- **Mes envies de jeu** : un onglet de l'accueil rassemble les jeux marqués « J'aimerais jouer » ; enregistrer une partie sur un jeu le retire.
- **Mon compte en quatre entrées** (votes, goûts, profil, données) : « Mes votes » liste tous les retours donnés, à modifier ou annuler.
- **Accès réservé aux membres** : une page de présentation publique, et toutes les autres pages derrière la connexion. L'inscription se
  fait par code d'invitation, pré-rempli par un lien `/inscription?code=…`, et la session démarre après confirmation de l'adresse e-mail.
- **Accueil** : titre qui suit l'heure, filtre de difficulté, périmètre « ludothèque de l'asso et des membres » ou « tout le catalogue », onglets
  Nouveautés, Oubliés et Par époque, invitation à renseigner BGG, MyLudo ou des parties tant qu'il n'y a pas d'historique.
- **À quoi on joue ?** : résultats en direct (sans bouton), trois onglets (ma ludothèque, l'association, tout le catalogue), 30 résultats par page
  avec « Voir plus de jeux », jeux de base et extensions séparés, filtre de difficulté, étiquettes « Nouveauté » et « À paraître ».
- **Mes parties** : regroupées par mois, avec bilan, filtres, statistiques, origine MyLudo et suppression d'une partie (jamais une
  partie importée). Import des **parties MyLudo**, rejouable sans doublon.
- **Fiche d'un jeu** : fiche technique compacte, boutons d'achat explicites et lien BoardGameGeek mis en avant, bloc d'enregistrement
  d'une partie, extensions toutes listées avec leur disponibilité.
- **Explorer** : bandeau avec filtres derrière « Filtres avancés ».
- **Administration** : sous-menu latéral, une page par section, vue d'ensemble « à traiter », commandes de tâches à copier.
- **Compte BGG** : on peut le désynchroniser et vider sa ludothèque.
- **Arrêt des tâches depuis l'administration** : une tâche en cours se laisse arrêter proprement (elle finit son lot) ou de force si elle ne
  répond plus ; une exécution restée « en cours » après la disparition de son processus se clôture de la même façon.
- **Description en français** : BoardGameGeek n'en fournit qu'une, en anglais. Elle est traduite automatiquement, sur nos
  serveurs (aucun texte envoyé à un tiers), signalée « Traduction automatique », avec un accès à l'original anglais. Ouvrir la
  fiche d'un jeu la traduit ; le reste du catalogue est traduit au fil de l'eau, la ludothèque de l'association en premier.
- **Édition française et d'origine** : la fiche d'un jeu indique l'éditeur et l'année de son édition d'origine et de son édition française, et montre la boîte française
  quand BoardGameGeek en a l'image. Le titre français est celui de l'édition au titre le plus répandu, plus la plus récente.
- **Icône du site** : la mascotte de l'association sert de favicon (onglet du navigateur, écran d'accueil d'un téléphone).
- **Import MyLudo** : le menu « Import » a trois onglets (compte BGG, collection MyLudo, parties MyLudo à venir). On dépose
  l'export CSV de sa ludothèque MyLudo ; les jeux sont rapprochés du catalogue, puis on départage les homonymes, on
  cherche les jeux introuvables ou on les laisse de côté. Rien n'est ajouté avant confirmation, et la note personnelle est reprise.
- **Ludothèque de l'association** : les administrateurs la renseignent par un export MyLudo ou par le compte BGG de
  l'association, la consultent et retirent un jeu mal importé.
- **Table de l'accueil** : de 1 à 8 joueurs et de 15 min à « peu importe », enregistrée sur le compte et reprise par la page
  de recommandation. Deux nouvelles rangées la suivent : « Ce que jouent les autres membres » (au moins deux joueurs
  distincts, sans jamais dire qui) et « Faciles à expliquer ».
- **Mes goûts** : un questionnaire de six styles au plus, sur l'accueil et dans Mon compte, rappelé tant qu'il n'est pas
  rempli. Il sert de profil à qui n'a ni compte BGG ni historique, et passe avant les goûts déduits de l'historique.
- **Démarrage à froid** : sans profil, l'accueil propose des nouveautés abordables au lieu de « pas de recommandations ».
- **Titres français** : les jeux portent le titre de leur édition française
  quand BoardGameGeek en connaît une ; la recherche trouve aussi bien le titre
  français que l'original, sans tenir compte des accents ni de la casse.
- Garde-fous de sécurité : limitation des tentatives de connexion et
  d'inscription.
- Mentions légales, politique de confidentialité et mention « Powered by BGG » avec lien retour, en pied de page.
- **Mon compte** : téléchargement de ses données (JSON) et suppression définitive du compte, avec confirmation par mot de passe.

### Modifié

- La **page d'aide** décrit l'inscription par invitation, les filtres de « À quoi on joue ? » et les retours sur les propositions.
- « Déjà joué » compte une partie enregistrée, une note BGG ou un vote « j'ai joué » ; la ludothèque range les jeux joués selon la même règle.
- La page « À quoi on joue ? » ne propose plus le bloc « Vos styles favoris » : les styles favoris sont présélectionnés dans « Style / Moteur ».
- Les nouveautés couvrent les **cinq dernières années** (trois auparavant) avec un bonus de récence continu, et la page
  « À découvrir » ajoute des jeux récents à sa sélection au lieu d'être dominée par les classiques.
- La recherche classe le titre exact en premier, puis les titres qui commencent par la saisie.
- Les suggestions de l'accueil excluent les extensions, et un même jeu n'y figure qu'une fois.
- L'export des données du compte inclut les goûts et la table enregistrés ; la politique de confidentialité les mentionne.
- Les données BoardGameGeek sont rafraîchies chaque nuit, à la cadence qu'il
  demande, au lieu de l'être pendant la consultation d'une fiche : les pages
  s'ouvrent plus vite et ne dépendent plus de sa disponibilité.
- L'import d'une collection BoardGameGeek n'interroge plus le service qu'une
  fois.

### Mise à jour

- Les migrations s'appliquent au démarrage. L'une d'elles remet les fiches déjà enrichies au rafraîchissement nocturne pour récupérer le vote
  de la communauté sur le nombre de joueurs : le filtre « idéal » se remplit en quelques nuits (aucun appel à BoardGameGeek pendant la mise à jour).
- Nouvelle variable `REGISTRATION_REQUIRES_CODE` (`1` : l'inscription exige un code d'invitation), à poser dans chaque environnement.

## [0.1.0] - 2026-06-07

### Ajouté

- Ludothèque personnelle importée depuis BoardGameGeek, avec notes personnelles.
- Recommandations dans la collection et hors collection, fiches de jeux,
  extensions et jeux similaires.
- Modèle de mécaniques (Engelstein) et thématiques configurables en
  administration.
- Journal de parties.

[Non publié]: https://github.com/mmagny89/aqoj/compare/v0.2.0...HEAD
[0.2.0]: https://github.com/mmagny89/aqoj/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/mmagny89/aqoj/releases/tag/v0.1.0
