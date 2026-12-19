# À quoi on joue ?

[![Qualité et déploiement](https://github.com/mmagny89/aqoj/actions/workflows/qualite.yml/badge.svg?branch=main)](https://github.com/mmagny89/aqoj/actions/workflows/qualite.yml)
[![Release](https://github.com/mmagny89/aqoj/actions/workflows/release.yml/badge.svg)](https://github.com/mmagny89/aqoj/actions/workflows/release.yml)
[![Version](https://img.shields.io/github/v/tag/mmagny89/aqoj?label=version&sort=semver)](CHANGELOG.md)
[![Licence propriétaire](https://img.shields.io/badge/licence-propri%C3%A9taire-lightgrey)](LICENSE)
[![Conventional Commits](https://img.shields.io/badge/Conventional_Commits-1.0.0-fe5196?logo=conventionalcommits&logoColor=white)](https://www.conventionalcommits.org/fr/v1.0.0/)
![PHP](https://img.shields.io/badge/PHP-8.5-777BB4?logo=php&logoColor=white)
![Symfony](https://img.shields.io/badge/Symfony-8.1-000000?logo=symfony&logoColor=white)
![React](https://img.shields.io/badge/React-18-61DAFB?logo=react&logoColor=black)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-18-4169E1?logo=postgresql&logoColor=white)
![FrankenPHP](https://img.shields.io/badge/FrankenPHP-1.13-5A4FCF)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)

Plateforme de découverte et de recommandation de jeux de société pour les membres de l'association Envie de Jouer, alimentée par BoardGameGeek (BGG). Beaucoup de membres n'ont pas de compte BGG (leur ludothèque est sur MyLudo, qui n'a pas d'API) : le site se sert de l'export CSV de MyLudo et de goûts déclarés, pas seulement de BGG.

## Stack technique

| Couche | Technologie |
|---|---|
| Backend | Symfony 8.2 — API JSON (PHP 8.5, FrankenPHP) |
| Frontend | React 19 + Vite 8 + TailwindCSS v4 |
| Base de données | PostgreSQL 18 |
| Serveur web | FrankenPHP (Caddy intégré), Traefik en frontal en staging et production |
| Traduction | LibreTranslate auto-hébergé (en→fr), service `libretranslate` |
| Conteneurisation | Docker Compose |

---

## Fonctionnalités

### Ludothèque personnelle
- Import de la collection depuis **BoardGameGeek** (pseudo BGG) ou depuis l'**export CSV de MyLudo** (voir « Imports »)
- Notes personnelles (1–10) reprises de BGG ou de MyLudo
- **« Je l'ai » / « Je ne l'ai plus »** sur la fiche et les cartes d'Explorer : on déclare soi-même ce qu'on possède, sans BGG ni MyLudo (120 modifications par heure et par membre)
- **Construire ma ludothèque** (`/ludotheque/construire`) : une grille de 24 jeux de base à cocher (ceux de la ludothèque de l'association d'abord, puis les plus possédés par les membres ; `GET /api/library/suggestions?page=N`), un compteur « N jeux dans ma ludothèque » et une recherche pour ajouter en série. Un jeu possédé par moins de 3 autres membres n'est jamais classé d'après ce compte (`owners` nul) ; aucun nom ni identifiant de membre n'est exposé ; aucun appel à BGG pour la grille
- Vue en deux onglets principaux :
  - **⭐ Déjà joués** — jeux notés sur BGG ou avec au moins une partie enregistrée, triés par note décroissante
  - **🎁 Pas encore joués** — les autres, triés alphabétiquement
- Chaque onglet dispose de deux sous-onglets **🎲 Jeux de base** et **➕ Extensions**
- Infinite scroll sur chaque onglet
- **Styles de jeu** (préférences) calculés automatiquement depuis la collection :
  - Façons de jouer les plus fréquentes (ex. construire son paquet, placer ses ouvriers…) et genres grand public (Familial, Stratégie…)
  - Catégories BGG favorites
  - Recalcul automatique si les préférences sont absentes

### Accueil
- **Bandeau** : le titre « À quoi on joue ? ce soir ? » (« ce matin », « cet après-midi »… selon l'heure) et des raccourcis vers les fonctionnalités (À quoi on joue ?, Ma ludothèque, Explorer, Mes parties, Scanner une boîte). Aucun filtre sur l'accueil : la table (joueurs, durée, difficulté) se règle sur la page de recommandation, qui la retient sur le compte.
- **À l'association** — deux rangées sur la ludothèque commune, sans filtre :
  - **Ce que jouent les autres membres** : jeux de base joués dans l'année par au moins deux joueurs distincts. Seuls des totaux sortent, jamais qui a joué.
  - **Faciles à expliquer** : jeux du catalogue de complexité ≤ 2,5, nouveautés favorisées.
- **Nouveautés pour vous** : jeux des **5 dernières années** proches de votre profil. Bonus de récence continu et seuil de confiance réduit pour les jeux peu votés.
- **Oubliés de votre ludothèque**, puis **Par époque** (décennies précédant les nouveautés).
- **Sans historique ni compte BGG** (démarrage à froid) : « Nouveautés à découvrir », jeux de base récents, abordables (complexité ≤ 3) et assez votés, sans filtre de mécanique, puis le questionnaire de goûts.
- **Mes envies de jeu** (premier onglet, absent s'il est vide) : les jeux marqués « J'aimerais jouer » ; enregistrer une partie sur un jeu le retire de la liste.
- Un même jeu ne s'affiche qu'une fois sur la page.

### On joue à plusieurs ? (bouton de `/recommander`)
Sur « À quoi on joue ? » (`/groupe` y redirige) : un membre décrit 1 à 8 invités, chacun par 1 à 6 jeux repères aimés, par un membre de la plateforme (qui a donné un nom affiché dans son compte et n'a pas refusé d'être proposé) ou sans rien (goûts inconnus). Il obtient les jeux qui conviennent au groupe, dans sa ludothèque, celle de l'association ou le catalogue, en jeux de base ou en extensions. Hors de sa ludothèque, ses jeux écartés ou déjà joués sont exclus. Rien n'est enregistré.

### Mes goûts (questionnaire)
- Jusqu'à six genres (les huit genres grand public : Enfants, Coopératif, Duo, Enquête, Ambiance, Rapide, Familial, Stratégie), à remplir sur l'accueil (démarrage à froid) ou dans **Mon compte → Mes goûts**, où on peut aussi tout effacer.
- Ils passent **avant** les goûts déduits de l'historique (notes, parties aimées), qui les complètent jusqu'à quatre clés (façons de jouer ou genres) ; le recalcul des préférences ne les efface jamais.
- Tant que rien n'est déclaré, l'accueil le rappelle (« Plus tard » masque le rappel une semaine).

### Mon compte
- Menu latéral à quatre entrées : **Mes votes** (tous les retours donnés, à modifier ou annuler, filtrables par verdict), **Mes goûts**, **Mon profil** (adhésion rattachée, mot de passe) et **Mes données** (export JSON, suppression définitive).
- L'inscription est **réservée aux adhérents** (mode `adhesion`) : e-mail du compte, mot de passe, **numéro d'adhérent** et **e-mail de l'adhésion** (prérempli avec celui du compte, modifiable) ; le lien « J'ai un code d'invitation » ouvre la seconde voie, pour les non-adhérents, et `/inscription?code=…` pré-remplit le code. Le mot de passe se saisit une seule fois.

### Imports
- **Compte BGG** : dans « Mon compte », entrée « Compte BGG » (lier son pseudo, importer, délier). Une fois lié, « Synchroniser avec BGG » de « Ma ludothèque » reprend la collection.
- **Ludothèque MyLudo** : bouton « Importer depuis MyLudo » de « Ma ludothèque » (`/ludotheque?import=myludo`). On dépose l'export CSV de sa ludothèque. MyLudo ne donne pas d'identifiant BGG : le fichier est rapproché du catalogue par le titre (avec ou sans sous-titre, sans accents ni ponctuation) et l'année d'édition. Une interface permet ensuite de **départager les homonymes**, de **chercher les jeux introuvables** ou de les laisser de côté. Les codes-barres de la colonne `EAN`, quand elle existe, sont conservés avec les jeux confirmés (voir `app/CLAUDE.md`, « Codes-barres »). Rien n'est ajouté avant la confirmation ; le fichier n'est pas conservé ; la note personnelle est reprise sans effacer une note existante.
- **Parties MyLudo** : bouton « Importer mes parties MyLudo » de « Mes parties » (`/parties?import=myludo`). On dépose l'export CSV des parties ; les jeux sont rapprochés du catalogue (comme la collection), puis seules les parties des jeux confirmés entrent dans « Mes parties » (date, nombre de joueurs, lieu, commentaire ; l'avis découle de la note du jeu). Le même fichier peut être rejoué sans créer de doublon, ce qui permet de traiter les jeux douteux après coup.
- **Ludothèque de l'association** : dans l'administration (`/admin/association`, « Ludothèque de l'asso »), un administrateur voit la liste, retire un jeu mal importé, ajoute un jeu à la main, importe un export MyLudo ou le compte BGG de l'association (pseudo obligatoire, jamais celui de l'administrateur). Elle alimente l'accueil et l'onglet « À l'association » de « À quoi on joue ? ».
- L'ancienne adresse `/importer?onglet=bgg|myludo|parties` redirige vers ces emplacements.

### Recommandations personnalisées (page « À quoi on joue ? »)
- **Dans ma ludothèque** — recommande parmi les jeux possédés, scorés par note personnelle + fraîcheur + qualité BGG
- **À l'association** — les jeux de la ludothèque de l'association et de tous les membres (le vôtre compris), sans seuil de note
- **Tout le catalogue** — suggère des jeux hors collection (qualité BGG ≥ 6.5), avec un lot de nouveautés ajouté à la sélection et une qualité notée de façon continue, pour que les jeux récents ne soient pas noyés par les classiques
- Les résultats arrivent à l'ouverture, selon les styles favoris (goûts déclarés d'abord) et la table enregistrée, puis **se mettent à jour à chaque changement** de critère (pas de bouton)
- **60 résultats** par page et par onglet, séparés en sous-onglets Jeux de base / Extensions
- **Filtres de contexte** (« qu'est-ce qu'on joue maintenant, avec ces gens et ce temps ? ») : des scénarios en un clic (« 4 joueurs · 1 h · léger ») et « déjà joué / jamais joué » en haut de la liste, le reste dans la barre latérale ; le choix est dans l'adresse, donc partageable. Seulement sur cette page (Explorer et Ma ludothèque n'en ont pas) :
  - Nombre de joueurs, en distinguant **jouable**, **conseillé** et **idéal** (vote de la communauté BGG, `suggested_numplayers`, rempli par l'enrichissement planifié)
  - Durée maximale (jauges pour les joueurs et la durée), difficulté en trois paliers (léger ≤ 2, moyen 2 à 3, costaud > 3), coopératif ou compétitif, âge du plus jeune joueur
  - Un jeu sans donnée (poids, durée, âge, sondage) reste affiché, étiqueté « inconnu » ; aucun appel à BGG à la requête
- Filtres disponibles dans la barre latérale :
  - **Genre de jeu** : les 8 genres grand public (Enfants, Coopératif, Duo, Enquête, Ambiance, Rapide, Familial, Stratégie), présélectionnés d'après les goûts déclarés
  - **Univers** : 10 univers (Fantastique, SF, Histoire, Nature et animaux, Horreur, Crime et espionnage, Aventure et pirates, Ville et commerce, Pop culture, Abstrait), regroupant les catégories BGG mappées dans l'interface admin
  - **Filtres avancés**, repliés par défaut (bouton à `aria-expanded`, accessibles au clavier) : les 13 façons de jouer
- **Retours sur les propositions** (accueil, « À l'association » et « Tout le catalogue ») : quatre boutons en icônes sur chaque carte, **Pas intéressé**, **Déjà joué, bof**, **J'aimerais jouer** et **J'ai joué, et j'aime**. Les trois premiers écartent le jeu des propositions (sauf « J'aimerais jouer », qui le garde) ; le retour s'annule pendant 8 s ou en rappuyant sur le bouton. Un jeu déjà joué et bien noté coche tout seul « J'ai joué, et j'aime » (« bof » s'il est mal noté), sans jamais écraser un choix du joueur.
- **Pourquoi ce jeu ?** : un lien discret sur chaque carte déplie « Parce que vous avez aimé X, et que vous aimez les mécaniques : … ».
- Les univers sont chargés dynamiquement depuis les mappings admin (plus de liste figée dans le code)
- « Vos styles favoris » reprend les goûts déclarés puis les façons de jouer et genres déduits de l'historique

### Taxonomie : genres, univers et façons de jouer
Le joueur ne voit que des mots courants. Tout est calculé côté serveur à l'enrichissement (et par `app:recompute-taxonomy`) :

| Niveau | Contenu | Où il apparaît |
|---|---|---|
| **8 genres** (trois au plus par jeu) | Enfants, Coopératif, Duo, Enquête, Ambiance, Rapide, Familial, Stratégie : règles en code (âge, durée, complexité, joueurs, catégories, mécaniques) | Fiche, cartes, recherche, recommandations, goûts |
| **10 univers** | regroupement des catégories BGG, éditable en admin | Fiche, filtres d'Explorer et de « À quoi on joue ? » |
| **13 façons de jouer** (verbes d'action) | placer ses ouvriers, construire son paquet, construire un moteur, se disputer des territoires, jouer ses cartes, enchérir et négocier, poser des tuiles, déplacer ses pions, gérer ses ressources, lancer les dés et tenter sa chance, bluffer et déduire, jouer ensemble, adresse / mémoire / rapidité | Filtres avancés repliés ; similarité et recommandations en interne |
| **Étiquettes de format** | Jouable en solo, Campagne (`isSolo`, `isCampaign`) | Fiche d'un jeu |

Chaque mécanique BGG reçoit un verbe, un attribut (solo, campagne) ou reste neutre : la table `mechanic_mapping` est éditable dans l'interface d'administration. Les mécaniques BGG précises restent consultables, repliées, sur la fiche. Un jeu sans donnée n'affiche rien et n'est jamais écarté.

### Fiches de jeux
- Genres et univers, étiquettes « Jouable en solo » / « Campagne », et les mécaniques BGG précises dans un bloc replié
- Description, complexité (1–5), joueurs, durée, note communauté + note personnelle
- **Description en français** : BGG n'en fournit qu'une, en anglais ; elle est traduite automatiquement sur place (LibreTranslate, aucun texte envoyé à un tiers), signalée « Traduction automatique », avec un accès à l'original. L'ouverture d'une fiche par un membre ne traduit pas sur le moment : elle demande la traduction, faite au prochain passage de nuit (ces jeux en premier) ; le planificateur traduit le reste, jeux de l'association en premier
- **Édition d'origine** (éditeur et année) et **édition française** quand BGG en connaît une : titre, éditeur, année, et **image de la boîte française** à la place de l'image d'origine (description, elle, reste en anglais : BGG n'en a qu'une)
- Lien direct vers la fiche BoardGameGeek (URL adaptée : `/boardgame/` ou `/boardgameexpansion/`)
- **Section Extensions** : liste des extensions connues avec indicateur de possession
- **Jeux similaires** : liste avec score de similarité (façons de jouer 30 %, catégories 20 %, mécaniques BGG 15 %, complexité 15 %, joueurs 10 %, durée 10 %), bouton "Voir 5 de plus" jusqu'à épuisement

#### Fiches d'extensions
Quand le jeu consulté est une extension :
- Section **Jeu de base** : fiche du jeu parent avec indicateur de possession
- Section **Autres extensions** : extensions sœurs du même jeu de base

### Thématiques admin
L'interface d'administration permet de rattacher chaque catégorie BGG (en anglais) à l'un des 10 univers, ou de la masquer ; libellé et emoji suivent l'univers.

Ces mappings alimentent directement les univers de la fiche, d'Explorer et de « À quoi on joue ? ».

### Page d'aide (`/aide`)
Explications sur le fonctionnement du site, des filtres de « À quoi on joue ? » (scénarios, jouable / conseillé / idéal, jeux « inconnus »), des retours sur les propositions, du modèle de recommandation, des genres, univers et façons de jouer, du score de similarité et du calcul de préférences.

### Recherche
- Recherche textuelle dans le catalogue (jusqu'à 200 résultats), le titre exact d'abord, puis les titres qui commencent par la saisie, puis le reste
- Inclut les extensions et packs promo
- Enrichissement automatique depuis BGG pour les jeux absents de la base

### Scanner une boîte (`/scanner`, F26)
- Depuis le bouton « Scanner une boîte » de « Ma ludothèque » (pas d'entrée de menu) : « Activer la caméra » (caméra arrière, coupée dès qu'un code est lu, en quittant la page ou quand l'onglet est masqué) ou « Saisir les chiffres ». EAN-13, EAN-8 et UPC-A.
- Code lié : la fiche du jeu s'ouvre. Boîte inconnue : on choisit le jeu, ce qui crée une **proposition** à modérer (jamais un lien validé), 20 par jour et par membre, imports MyLudo compris.
- L'image ne quitte pas le navigateur ; lecture par `barcode-detector` (WebAssembly servi par le site, aucun CDN). API : `GET /api/barcodes/{code}` et `POST /api/barcodes/{code}/proposals {gameId}`, membres connectés, aucun appel à BGG.
- Essai sur téléphone : HTTPS local à la demande, voir `README.docker.md`.
- **Scanner mes boîtes** (F28, « Construire ma ludothèque ») : la caméra reste ouverte d'une boîte à l'autre ; chaque jeu lu s'ajoute seulement par « Je l'ai », un jeu possédé est signalé, une boîte inconnue se choisit sur place (même proposition que ci-dessus).
- **Notes des jeux** (F29 et F30 : bloc « Ma note » de la fiche, dix étoiles sur deux rangées, demi-points, suppression ; une note saisie sur un jeu joué alimente aussi le retour automatique « j'ai aimé » / « bof ») : `PUT` et `DELETE /api/games/{id}/rating` (1 à 10 par demi-point, 120 écritures par heure et par membre) ; la note saisie prime sur la note importée (vue `user_game_rating_effective`), la fiche rend `myRating` et `myRatingSource`, et les goûts, recommandations, filtre « déjà joué » et export la prennent en compte. F31 : le formulaire de partie (fiche et « Mes parties ») propose « Note du jeu » pour un jeu non noté ; `POST /api/sessions` accepte `gameRating` (1 à 10 par demi-point, 422 sinon), écrit dans la même transaction que la partie et ignoré sans erreur si le jeu a déjà une note effective.

### Administration
- Gestion des mappings mécaniques BGG → verbes d'action, attribut (solo, campagne) ou neutre ; les mécaniques « à classer » sont en tête et n'écartent rien
- Gestion des catégories BGG → univers (ou masquées)
- Recalcul en masse des verbes, attributs et genres pour tous les jeux en base
- Visualisation des mécaniques BGG non encore classées, triées par fréquence
- Session : un jeton dure 8 h et se renouvelle tout seul tant que vous utilisez l'application (au plus 30 jours après la dernière connexion) ; changer son mot de passe déconnecte les autres appareils. L'API publique est plafonnée par adresse (catalogue 240 requêtes par minute) et répond `X-RateLimit-*` et `Retry-After`.
- Mot de passe : l'œil affiche ou masque la saisie ; « Mot de passe oublié ? » envoie par e-mail un lien valable une heure et à usage unique (l'empreinte seule est stockée, la réponse est la même que le compte existe ou non) ; « Mon compte » change le mot de passe (exige l'actuel, déconnecte les autres appareils, avertit par e-mail) et enregistre le **numéro d'adhérent** (EDJ-0123, saisi par la personne, non vérifié ; visible et cherchable par l'administration).
- Confirmation d'adresse : l'inscription n'ouvre aucune session. Un e-mail envoie un lien valable sept jours, à usage unique ; l'ouvrir confirme l'adresse et connecte. Tant qu'elle n'est pas confirmée, la connexion répond « Adresse e-mail non confirmée » (mot de passe juste seulement) et propose de renvoyer le lien. Réinitialiser son mot de passe confirme aussi l'adresse. Les comptes jamais confirmés sont supprimés au bout de 14 jours (ménage du dimanche), et les comptes antérieurs sont réputés confirmés. L'administration les repère par l'étiquette « Non confirmé ».
- Adhésion (F11) : en mode `adhesion`, l'inscription et le rattachement appellent le site de l'association (edj, `POST /api/aqoj/adhesion/verifier`, appel de serveur à serveur signé par HMAC-SHA256 avec `AQOJ_PARTAGE_SECRET`, délai 5 s). Réponse positive : compte `member` créé avec `membership_number` (unique : un numéro = un compte) et `membership_valid_until` ; **l'e-mail d'adhésion n'est jamais stocké ni journalisé**. Un seul message négatif (« Numéro, e-mail ou adhésion non valides. Voir avec l'association. ») pour tous les refus ; edj coupé ou en erreur : « Vérification momentanément impossible, réessayez plus tard » (503), rien de créé, aucun code consommé. Seuls les **échecs** comptent : 6 par adresse et numéro en 10 min, 20 par adresse en 10 min, 30 par numéro en 1 h (429 avec `Retry-After`), en plus des 5 inscriptions par heure et par adresse. **Comptes existants** : un `member` sans numéro rattaché reçoit 403 `adhesion_requise` sur toute l'API sauf `/api/auth/*` et `POST /api/account/membership`, et le front l'envoie sur `/compte/adhesion` ; rien n'est supprimé. Dispensés : `vip`, administrateurs, et comptes créés par un code d'invitation à case « dispense d'adhésion » cochée (onglet Membres de `/admin`, ou `app:invitation:create … --dispense`). Un code sans dispense exige aussi l'adhésion en mode `adhesion`. `GET /api/auth/registration` rend `{mode}`. **Revérification nocturne (F12)** : voir « Tâches planifiées ». Un compte dont l'adhésion n'est pas renouvelée passe en « adhésion expirée » (`app_user.membership_expired`) : mêmes restrictions qu'un compte sans adhésion (403 `adhesion_requise`, message « Votre adhésion n'est plus à jour »), mais numéro, ludothèque et goûts sont conservés ; `/compte/adhesion` le réactive après renouvellement.
- Rôles : un compte est **Membre** ou **VIP** (le statut administrateur est à part). Le code d'invitation (voie des non-adhérents, ou seule voie en mode `code`) est créé dans l'onglet Membres de `/admin` ou par `app:invitation:create "<libellé>" --role=member|vip --uses=N --until=AAAA-MM-JJ [--dispense]` ; il accorde son rôle, sert N fois, expire et se révoque. `app:user:role <e-mail> member|vip` change un rôle, `app:user:admin <e-mail> [--revoke]` donne ou retire l'administration (jamais depuis l'interface). Le site est **réservé aux membres connectés** : un visiteur ne voit qu'une page de présentation (accès réservé aux adhérents d'Envie de jouer), la connexion et l'inscription ; seule l'API `/api/catalogue` (lecture seule, pour BG-TCG) reste publique.
- Codes-barres (`/admin/codes-barres`, administrateurs) : file des codes proposés (la plus ancienne d'abord, 20 par page), à valider (le lien devient `admin`, les autres propositions du code sont supprimées ; remplacer un lien existant demande une confirmation) ou à refuser (le lien ne change pas) ; recherche par code ou par jeu parmi les liens validés pour en changer le jeu ou les retirer. L'auteur d'une proposition disparaît avec elle.
- Tableau de bord (`/admin`, six onglets : Catalogue, Tâches, Explorer, Membres, Communauté, Mappings ; l'onglet courant est dans l'URL, `?onglet=`) : dernière exécution et historique des tâches d'import et de synchronisation (bilan chiffré, durée, erreur), puis explorateur du catalogue filtrable (à enrichir, jamais demandés à BGG, sans réponse de BGG, à rafraîchir, sans image, extensions sans jeu de base…) avec fiche de diagnostic ; lecture seule. L'onglet Tâches permet d'**arrêter** une tâche en cours (elle finit son lot, l'enregistre et rend la main) puis, si elle ne réagit plus, de **forcer l'arrêt** (avec confirmation ; le lot en cours est perdu) ; c'est aussi ainsi qu'on clôture une exécution restée « en cours » dont le processus a disparu

---

## Tâches planifiées

Le service `worker` (planificateur Symfony, `app/src/Scheduler/MainSchedule.php`) exécute quatre tâches BGG, la revérification des adhésions et la purge des recommandations chaque nuit, la synchronisation des vidéos chaque lundi et une tâche de traduction toutes les dix minutes, heure de Paris.
Les horaires se changent par les variables `BGG_*_CRON` (voir « Variables d'environnement ») : la préproduction décale les siens,
car elle partage le jeton BGG avec la production.
Aucun appel BGG n'est fait pendant la requête d'un joueur, hormis trois exceptions bornées : l'import de sa collection, le premier enrichissement d'une fiche encore vide (un essai par jour et par jeu) et le repli de la recherche textuelle (mis en cache 24 h).
Une tâche qui échoue écrit sur le canal `messenger` ; en préproduction et en production, une erreur envoie un e-mail à `ALERT_EMAIL` (au plus un par heure et par erreur).

```
1h00  app:bgg:enrich-pending --mode=resync  →  Resync incrémental (300 jeux/nuit)
2h00  app:bgg:enrich-pending --mode=pending →  Premiers enrichissements CSV
3h00  app:bgg:sync-new                      →  Nouveautés BGG (Hot List + année)
4h00  app:bgg:import-csv                    →  Import ZIP BGG si disponible
*/10  app:translate:descriptions            →  Traduction des descriptions (60 jeux au plus, 3 min au plus)
0h30  app:membership:reverify               →  Revérification des adhésions auprès d'edj (F12)
3h15  app:recommendations:purge             →  Purge des recommandations signées périmées
lun 6h app:videos:sync                       →  Vidéos LudoChrono (F16, `VIDEOS_SYNC_CRON`)
```

**Revérification des adhésions (F12, `app:membership:reverify`, 0 h 30, mode `adhesion` seulement)** : pour chaque compte `member` rattaché (hors administrateurs et dispensés) dont la fin de saison est passée ou tombe dans les 7 jours, appel `statut` d'edj avec le numéro seul. Adhésion à jour : la date de fin est repoussée. Sinon, le compte est marqué « adhésion expirée » quand la fin de saison est dépassée de plus de 7 jours (le temps du renouvellement côté association) ; avant, il reste actif. edj injoignable : l'exécution s'arrête, aucun compte n'est modifié, et la 3ᵉ nuit consécutive une alerte part à `ALERT_EMAIL`. Le passage est inscrit dans le journal des tâches (`job_run`, onglet Tâches de `/admin`) avec des compteurs seulement (vérifiés, prolongés, expirés, tolérés, en erreur), jamais un numéro ni une adresse. Aucun appel BGG : pas de `BggJobLock`. Après toute modification de `MainSchedule` : `docker compose restart worker`. À la main : `docker compose exec php php bin/console app:membership:reverify`.

### Détail de chaque tâche

#### 1h00 — Resync incrémental
Rafraîchit les données BGG des jeux déjà enrichis (description, note, rang, extensions…).  
Priorité aux jeux les plus anciennement synchronisés (`last_synced_at ASC`).  
Avec ~9 000 jeux et 300/nuit → **cycle complet en ~30 jours**.

#### 2h00 — Premier enrichissement CSV
Traite les jeux importés via CSV BGG (`source=bgg_csv`) qui n'ont jamais été appelés via l'API BGG.  
Priorité par rang BGG croissant (jeux populaires d'abord).

#### 3h00 — Nouveautés BGG
1. Récupère la **BGG Hot List** (top 50 jeux du moment)
2. Recherche les jeux publiés cette **année** sur BGG
3. Importe en base uniquement les jeux absents

#### 4h00 — Import CSV BGG
Importe le catalogue complet depuis un fichier ZIP déposé dans `app/var/imports/bgg/`.  
Ne fait rien si aucun fichier n'est présent.

#### Toutes les 10 minutes, de 2 h à 6 h — Traduction des descriptions
Traduit en français, avec le service local `libretranslate`, les descriptions que BGG ne fournit qu'en anglais.
Ordre : jeux dont un membre a ouvert la fiche (plus anciennes demandes d’abord), jeux de la ludothèque de l’association, jeux possédés par des membres, puis les mieux classés. Un jeu n'est traduit
qu'une fois (sauf si BGG change sa description), et un échec n'est retenté qu'au bout d'un jour. Le passage s'interrompt
après trois échecs sans succès (service arrêté). Aucun appel BGG, donc l'horaire (`TRANSLATE_CRON`) est le même partout.

### Consulter les tâches

```bash
# Prochains passages
docker compose exec php php bin/console debug:scheduler

# Journal du planificateur (les commandes écrivent ici leur progression)
docker compose logs -f worker
```

Après toute modification de `MainSchedule` ou d'une commande planifiée : `docker compose restart worker`.

---

## Installation

### 1. Cloner le dépôt

```bash
git clone <url-du-repo> aqoj
cd aqoj
```

### 2. Configurer les variables d'environnement

**Infrastructure Docker** : le `.env` de la racine est commité et suffit en développement (ports, versions d'images, mot de passe de développement de PostgreSQL). Rien à copier.

**Application Symfony** (dans `app/`) :

```bash
cp app/.env app/.env.local
```

Éditer `app/.env.local` (non commité, monté dans le conteneur) :

```dotenv
APP_SECRET=changeme            # générer avec : docker compose exec php php -r "echo bin2hex(random_bytes(32));"
JWT_SECRET=changeme            # idem
BGG_TOKEN=                     # jeton d'application BGG
```

> `DATABASE_URL`, `MAILER_DSN` et les autres variables d'infrastructure sont injectés par Docker Compose — ne pas les définir dans `app/.env.local`.

### 3. Lancer la stack

```bash
docker compose --profile frontend up -d --build --wait
```

(ou `make up`). Les dépendances PHP (`vendor/`) et Node.js (`node_modules/`) s'installent automatiquement au premier lancement.
Le profil `frontend` démarre le serveur de développement du front ; sans lui, seule l'API tourne.

### 4. Peupler la base

```bash
# Option A — quelques jeux populaires pour démarrer vite
docker compose exec php php bin/console app:games:seed

# Option B — catalogue complet depuis un ZIP BGG (voir section "Mettre à jour le catalogue")
docker compose exec php php bin/console app:bgg:import-csv --include-expansions
# ou, depuis un CSV déjà extrait : app:import:catalogue <fichier> --source=bgg --include-expansions --no-debug
docker compose exec php php bin/console app:bgg:enrich-pending --mode=pending --limit=200
docker compose exec php php bin/console app:bgg:relink-expansions
```

---

## URLs

| Service | URL |
|---|---|
| Frontend (Vite) | http://localhost:5173 |
| API Symfony | https://localhost/api/health (certificat local : accepter l'avertissement) |
| Catalogue des jeux (lecture seule, pour BG-TCG) | https://localhost/api/catalogue/games?itemsPerPage=10 ; interface Swagger UI : https://localhost/api/docs (dev) |
| E-mails de développement (Mailpit) | http://localhost:8025 |

---

## Développement

### Live reload

| Modification | Comportement |
|---|---|
| Fichier React / CSS | Hot Module Replacement instantané (Vite HMR) |
| Fichier PHP / Symfony | Rechargement automatique du worker FrankenPHP ; `docker compose restart worker` pour le planificateur |
| `composer.json` ou `package.json` | Rebuild requis (`make build`) |
| `Dockerfile` | Rebuild requis |

### Raccourcis Make

```bash
make up              # Démarrer en arrière-plan
make down            # Arrêter
make build           # Rebuild complet
make logs            # Logs en temps réel
make shell-php       # Shell PHP
make shell-node      # Shell Node
make qualite         # PHPStan, PHPUnit, ESLint, Vitest
make console cmd="cache:clear"   # Commande Symfony
```

---

## Structure du projet

```
aqoj/
├── compose.yml                     # Socle commun (php, worker, database)
├── compose.{dev,staging,prod}.yml  # Un override par environnement
├── .env                            # Variables Compose (commité, sans secret)
├── .env.{staging,prod}.local.dist  # Modèles de secrets de déploiement
├── Makefile
├── outils/                         # Outils d'exploitation (déploiement, secrets)
│
├── docker/
│   ├── php/                        # Dockerfile FrankenPHP (stages dev, prod, staging), Caddyfile
│   └── node/Dockerfile             # Serveur de développement du front
│
├── app/                            # Symfony 8.2 — API JSON
│   ├── src/
│   │   ├── Command/                # Commandes CLI (import et enrichissement BGG, comptes, ménage…)
│   │   │   ├── ImportCatalogueCommand.php  # app:import:catalogue <fichier> --source=bgg
│   │   │   ├── ImportBggCsvCommand.php     # ZIP déposé → importeur (tâche planifiée)
│   │   │   ├── EnrichGamesPendingCommand.php
│   │   │   ├── SyncBggNewReleasesCommand.php
│   │   │   └── …                           # RelinkExpansions, RecomputeTaxonomy, SeedGames, comptes, purge
│   │   ├── Controller/             # Endpoints API
│   │   │   ├── AuthController.php, AccountController.php
│   │   │   ├── GameController.php          # catalogue, recherche, recommandations, accueil
│   │   │   ├── BggController.php           # import BGG (ma ludothèque ou celle de l'association)
│   │   │   ├── MyLudoController.php        # import MyLudo : analyse puis confirmation
│   │   │   ├── UserPreferenceController.php # préférences, goûts (PUT /user/taste), table (PUT /user/table)
│   │   │   ├── GameFeedbackController.php  # retours sur les propositions, envies de jeu, historique des votes
│   │   │   ├── SessionController.php       # parties jouées
│   │   │   └── Admin*Controller.php        # statistiques, membres, invitations, catalogue, mappings, ludothèque de l'asso
│   │   ├── Membership/             # Vérification d'adhésion auprès d'edj : client signé, plafonds d'échecs, mode d'inscription
│   │   ├── Entity/                 # Game, User, UserPreference, GameSession, InvitationCode, mappings
│   │   ├── Repository/             # Requêtes DB (dont UserGame et AssociationGame, en DBAL)
│   │   ├── MyLudo/                 # CsvParser (export MyLudo) et Matcher (rapprochement avec le catalogue)
│   │   ├── Scheduler/              # Planification des tâches BGG (worker)
│   │   ├── Catalogue/              # Import : sources (Import/), rapprochement (CatalogueImporter)
│   │   ├── Security/               # Authentification JWT du pare-feu
│   │   └── Service/                # Logique métier
│   │       ├── BggApiService.php         # Appels API BGG
│   │       ├── ContextFilters.php        # filtres de contexte de « À quoi on joue ? » (joueurs idéal/conseillé, poids, mode, âge, joué)
│   │       ├── GameEnrichmentService.php # Hydratation des entités
│   │       ├── MechanicFamilyResolver.php
│   │       ├── RecommendationService.php # accueil, découverte, table du soir, démarrage à froid
│   │       └── UserPreferenceService.php
│   └── migrations/                 # Migrations Doctrine (SQL écrit à la main)
│
└── frontend/                       # React 19 + Vite + Tailwind v4 (build statique servi par FrankenPHP)
    └── src/
        ├── pages/
        │   ├── HomePage.jsx           # Accueil : table, pour votre table, nouveautés, goûts
        │   ├── RecommendationPage.jsx # Recommandations (filtres de contexte, genres, univers)
        │   ├── LibraryPage.jsx        # Ludothèque (sous-onglets base/ext)
        │   ├── AccountPage.jsx        # Compte : adhésion, goûts, mot de passe, données
        │   ├── GameDetailPage.jsx     # Fiche jeu + extensions + similarité
        │   ├── SearchPage.jsx, SessionsPage.jsx
        │   ├── HelpPage.jsx           # /aide — fonctionnement du site
        │   └── Admin*.jsx             # Tableau de bord, mécaniques, thèmes
        ├── components/
        │   ├── GameCard.jsx           # Carte jeu (badge extension, % similarité)
        │   ├── TasteForm.jsx          # Questionnaire de goûts (accueil et compte)
        │   ├── ContextFilters.jsx     # Scénarios, « joué » et jauge des filtres de « À quoi on joue ? »
        │   ├── GameFeedback.jsx, VoteHistory.jsx  # Boutons de retour, explication, historique des votes
        │   ├── ImportBggTab.jsx, ImportMyLudoTab.jsx  # Import BGG (compte) et MyLudo (LibraryImportPanel, rapprochement)
        │   ├── AssociationLibraryPanel.jsx            # Contenu de la ludothèque de l'asso (admin)
        │   ├── GamePicker.jsx         # Choisir un jeu dans la base (recherche locale)
        │   └── AppShell.jsx           # Coque : rail latéral, barre d'onglets, recherche
        ├── hooks/                     # useGameFeedback, useContextFilters (filtres portés par l'adresse)
        ├── utils/
        │   ├── contexte.js            # Filtres de contexte : adresse, API, étiquettes « inconnu »
        │   └── verbes.js              # 13 verbes, 8 genres, étiquettes de format (libellés courants)
        └── api.js                     # Appels API centralisés
```

---

## Variables d'environnement

### `.env` (racine) — Docker Compose

Commité, sans secret. En préproduction et production, il est **remplacé** (pas complété) par `--env-file .env.staging.local` ou `.env.prod.local`, créés à partir des `.dist`.

| Variable | Description | Dev | Prod |
|---|---|---|---|
| `ENV` | Suffixe des noms de projet, conteneurs, réseau et volumes | `dev` | `prod` |
| `POSTGRES_*` | Base PostgreSQL | valeurs de dev du `.env` | mot de passe fort |
| `SERVER_NAME` | Domaine routé par Traefik | — | `mondomaine.fr` |
| `SYMFONY_TRUSTED_PROXIES` | Proxies de confiance (adresse du client) | *(vide)* | `private_ranges` |
| `MAILER_DSN`, `MAILER_FROM` | Transport et expéditeur des e-mails | Mailpit | transport réel |
| `ALERT_EMAIL` | Destinataire des alertes d'échec de tâche | `alerte@aqoj.test` | adresse réelle |
| `PUBLIC_URL` | Adresse publique du site, pour les liens des e-mails (jamais déduite de l'en-tête Host) | `http://localhost:5173` | `https://<domaine>` |
| `REGISTRATION_MODE` | Inscription : `adhesion` (numéro d'adhérent vérifié auprès d'edj, code en seconde voie), `code` (code obligatoire) ou `libre`. Vide refusé, valeur inconnue = `adhesion` | `libre` | `adhesion` |
| `EDJ_URL` | Adresse du site d'edj (`https://<domaine>`), pour la vérification d'adhésion | *(vide)* | adresse d'edj |
| `ALTCHA_HMAC_SECRET` | Secret de signature des défis anti-robot ALTCHA (connexion, inscription, mot de passe oublié). Vide hors production = désactivé ; **vide en production = tout est refusé** ; à tirer par environnement (`openssl rand -hex 32`) | défini par `compose.dev.yml` | `.env.prod.local` (obligatoire) |
| `AQOJ_PARTAGE_SECRET` | Secret partagé avec edj (même valeur que côté edj), jamais committé ; absent ou `EDJ_URL` vide : vérification « momentanément impossible » | *(vide)* | `.env.prod.local` |
| `BGG_*_CRON` | Horaires des quatre tâches BGG (heure de Paris) | 1 h, 2 h, 3 h, 4 h | décalés en préproduction |
| `TRANSLATE_CRON` | Horaire de la traduction des descriptions | toutes les 10 min, de 2 h à 6 h | idem |
| `VIDEOS_SYNC_CRON` | Horaire de la synchronisation des vidéos LudoChrono (F16) | lundi 6 h | idem |
| `YOUTUBE_API_KEY`, `LUDOCHRONO_PLAYLIST_ID` | Clé YouTube Data API et playlist LudoChrono, jamais committées ; vides, `app:videos:sync` s'arrête sans appel | *(vides)* | `.env.prod.local` |
| `LIBRETRANSLATE_VERSION` | Version de l'image LibreTranslate | `1.9.6` | idem |
| `APP_SECRET`, `JWT_SECRET`, `BGG_TOKEN` | Secrets applicatifs | `app/.env.local` | `.env.prod.local` |

### `app/.env.local` — développement uniquement

| Variable | Description |
|---|---|
| `APP_SECRET` | Clé secrète Symfony |
| `JWT_SECRET` | Clé de signature des jetons de session |
| `BGG_TOKEN` | Jeton d'application BoardGameGeek |

---

## Production

Staging et production s'exécutent derrière Traefik (réseau externe `traefik`), sur un serveur préparé selon `README.docker.md`.
L'image de production embarque le build statique du front (`frontend/dist` → `/srv/frontend`) et n'a ni Node ni dépendances de développement ; le worker partage cette image.

```bash
# Construire l'image de production en local pour la vérifier
COMPOSE_FILE=compose.yml TARGET=prod docker compose build php
```

**Mise en service : suivre la liste de `README.docker.md` (« Liste de mise en service »)**, dans l'ordre : variables obligatoires dont `ALTCHA_HMAC_SECRET`, Traefik, clone et secrets, premier déploiement, comptes, sauvegarde. Déploiement : `README.docker.md` (infrastructure) et `outils/` (déploiement, secrets). Les jobs de déploiement du workflow `.github/workflows/qualite.yml` ne s'activent qu'une fois posées les variables de dépôt `DEPLOIEMENT_PROD` (pour `main`) et `DEPLOIEMENT_STAGING` (pour `develop`), à `oui`. Le détail de ce qui se configure dans GitHub : `GITHUB.md`.

---

## Projet

[`CHANGELOG.md`](CHANGELOG.md) · [`CONTRIBUTING.md`](CONTRIBUTING.md) · [`SECURITY.md`](SECURITY.md) · [`LICENSE`](LICENSE)

Qualité : `make qualite` (PHPStan, PHPUnit, ESLint, Vitest) ; la même chaîne tourne dans GitHub Actions.

Les données de jeux viennent de [BoardGameGeek](https://boardgamegeek.com).

Pages légales : l'éditeur, le contact et l'hébergeur s'affichent depuis `frontend/src/legal.js` (association Envie de Jouer, d'après enviedejouer89.fr/mentions-legales ; hébergeur Hostinger ; e-mails Brevo). Le fichier lit des variables de build `VITE_PUBLISHER_*`, `VITE_PUBLICATION_DIRECTOR`, `VITE_CONTACT_EMAIL`, `VITE_HOST_*` et `VITE_EDJ_SITE_URL`, mais **le `Dockerfile` de production ne les transmet pas** (aucun `ARG`) : l'image embarque les valeurs par défaut du fichier. Pour les changer, modifier `legal.js`, ou ajouter les `ARG`/`ENV` à l'étape `frontend_builder` puis les passer en `build.args`. À relire avant la mise en ligne. Les journaux Docker sont plafonnés (`x-journaux` dans `compose.yml`, voir `README.docker.md`) ; la politique de confidentialité le décrit, à tenir à jour avec toute modification.
