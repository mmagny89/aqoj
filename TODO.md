# TODO — À quoi on joue

Feuille de route issue de l'audit du 2026-12-15.

**Cible** : les membres de l'association Envie de Jouer, des consommateurs de jeux qui cherchent des conseils, des explications de règles et des idées (« ça, ce serait parfait pour toi », « super cadeau de Noël »). Il ne s'agit pas de concurrencer Ludokase : la gestion d'asso (tournois, JDR, wargame) reste hors périmètre.

Chaque chantier marqué *fiche* passe par `/specifier` avant le code (`rules/conduite-projet.md`).

## 0. Prérequis

- [ ] **Préproduction en ligne** : préparer le serveur (Traefik, secrets), puis poser `DEPLOIEMENT_STAGING=oui`.
- [ ] **Faire tester par 5 à 10 membres** et recueillir leurs retours, surtout sur la taxonomie et le vocabulaire.

## 1. Simplifier la taxonomie — priorité, *fiche*

Constat : le joueur voit une centaine d'étiquettes, dans trois systèmes qui se recoupent.
- 18 familles de mécaniques au vocabulaire de spécialiste (Engelstein).
- 56 thèmes, dont beaucoup inutiles pour notre public (Guerre de Corée, Révolution américaine…).
- 26 « types » qui mélangent mécaniques, publics et formats.
- Des doublons entre ces systèmes : Contrôle de territoire / de zone, Temps réel, Adresse.

Fait (lots 0 à 3, `docs/pilotage/backlog.md`) :
- [x] **Table de correspondance** validée (`docs/specifications/taxonomie-correspondance.md`).
- [x] **8 genres grand public**, calculés côté serveur.
- [x] **10 univers au lieu de 56 thèmes.**
- [x] **Modèle Engelstein supprimé** (décision du 2026-12-15) : remplacé par 13 verbes d'action, visibles seulement dans les filtres avancés, repliés.
- [x] **Dictionnaire en langage courant** : chaque verbe a son libellé (« poser des tuiles », « gérer ses ressources »). Il sert aussi au résumé en 30 secondes (§3).
- [ ] **Recalage des poids de la similarité** (facultatif, reporté) : sur 10 jeux de référence choisis avec Mylène (fiche F06). Les poids actuels (30/20/15/15/10/10) restent en service.

## 2. Inscription réservée aux adhérents — fiches F10 à F12 livrées dans `develop` (rien de poussé)

Les adhérents sont dans le site de l'asso (dépôt `edj`, entité `Member` avec `number`, en production). Ils n'y ont pas de compte : pas de SSO à prévoir.

Fait (`docs/pilotage/backlog-adhesion.md`) :
- [x] **Côté edj (F10)** : vérification serveur à serveur signée (HMAC), `verifier` (numéro + e-mail) et `statut` (numéro seul), une seule réponse négative, débit limité (30/min par IP, 120/min global), secret jamais committé. Mergé dans `edj/develop`.
- [x] **Côté aqoj (F11)** : inscription par numéro + e-mail d'adhésion, codes d'invitation conservés (dispense d'adhésion cochée par l'admin), rattachement des comptes existants (obligatoire : 403 `adhesion_requise` sinon), `REGISTRATION_MODE` (`adhesion` par défaut).
- [x] **Ne stocker que** le numéro et la date de fin ; l'ancien numéro déclaré (`member_number`) est supprimé.
- [x] **Revérification nocturne (F12)** : `app:membership:reverify` à 0 h 30, 7 jours de tolérance, compte conservé. Pas de relance par e-mail avant expiration.
- [x] **Pages de confidentialité** d'aqoj et d'edj mises à jour.
- [x] **Essai réel aqoj → edj en local** : signature acceptée, cas actif et inactifs conformes (TLS auto-signé contourné pour l'essai).

Reste, avant la mise en service :
- [ ] **Pousser** `edj/develop` et `aqoj/develop` (Mylène pousse).
- [ ] **Poser sur les serveurs** `AQOJ_PARTAGE_SECRET` (identique des deux côtés, jamais committé) et `EDJ_URL` (aqoj) ; `docker compose restart worker` après déploiement.
- [ ] **Vérifier sur le serveur d'edj** que Traefik et FrankenPHP routent `/api/aqoj/*` et transmettent l'IP cliente (sinon le plafond par IP porte sur celle du proxy).
- [ ] **Faire relire** l'article de confidentialité d'edj par le bureau.
- [ ] **Parcours complet par l'application** avec un vrai certificat (l'essai local a contourné le TLS).
- [ ] **Membres sans e-mail** (famille, mineurs) : ils ne peuvent pas s'inscrire seuls ; prévoir la création de compte par un animateur (fiche à écrire si besoin).
- [ ] **Facultatif** : le 429 d'edj est traité comme une panne ; verrou d'inscription d'un numéro après 30 échecs (un tiers peut le provoquer) ; course sur l'e-mail confondue avec un numéro pris.

## 3. Comprendre un jeu sans lire la règle — *fiche*

### Vidéos de règles LudoChrono (Ludovox)
La playlist compte 3 886 vidéos de 2 à 10 minutes, avec environ une nouveauté par jour. Les titres suivent le format « Ludochrono - <titre FR> ».

Fiches F16 et F17 livrées (`docs/pilotage/backlog-comprendre.md`). Essai réel du 2026-12-15 : 3 886 vidéos vues, 2 010 rattachées automatiquement, 1 851 en attente dans la file admin ; un second passage ne crée rien (idempotent).
- [x] **Clé d'API YouTube Data** et identifiant de playlist : posés dans `.env.local` ; `make up` les exporte vers le seul `worker` (Compose ne lit pas `.env.local`).
- [x] **Tâche planifiée** (F16) : premier passage complet, puis une passe par semaine (`VIDEOS_SYNC_CRON`). Lancement manuel : `docker compose exec worker php bin/console app:videos:sync` (pas `php`, qui n'a pas les clés, voulu).
- [x] **Rapprochement** du titre avec `Game.name` et file admin pour les cas douteux (F16, F17).
- [x] **Sur la fiche** : miniature et bouton lecture, vidéo chargée au clic (F17).
- [x] **CSP** : `youtube-nocookie.com` et `i.ytimg.com` dans `docker/php/Caddyfile`.
- [x] **Page de confidentialité** mise à jour.
- [ ] **Vider la file des 1 851 vidéos en attente** (rattachement à la main, ou amélioration du rapprochement si l'écart vient des noms de jeux).
- [ ] **Poser en préproduction et en production** `YOUTUBE_API_KEY`, `LUDOCHRONO_PLAYLIST_ID`, `VIDEOS_SYNC_CRON` ; `docker compose restart worker` après déploiement.

### Résumé en 30 secondes, généré
- [x] **Fiche résumée générée** (F14, livrée) à partir des données en base, par exemple :
  > *Coopératif · 2 à 4 joueurs (idéal à 3) · 45 min · dès 10 ans · niveau intermédiaire. On y pose des tuiles et on gère ses ressources. Ça plaira si vous avez aimé Azul.*
- [x] **« Mot de l'asso »** (F15 et rôle animateur F13, livrés ; `app:user:animator <e-mail>` pour nommer un animateur) facultatif, écrit à la main seulement pour les coups de cœur.
- [x] **« Qui peut m'expliquer ? »** (F18, livrée) : volontaires qui cochent « Je veux bien expliquer ce jeu », liste sur la fiche, nom affiché saisi au clic.

## 4. « Parfait pour toi » — *fiche*

- [x] **Questionnaire de goûts par jeux repères** (F19, F20 livrées, lot 1 ; rien de poussé) : « Lesquels as-tu aimés ? », avec une douzaine de jeux connus en images, à la place des noms de mécaniques. Il règle aussi le démarrage à froid.
- [x] **Recommandation signée par l'asso** (F22, F23 livrées, lot 3 ; rien de poussé) : un animateur pousse un jeu à un membre ou à une sélection, avec son mot.
- [x] **Assistant « Ce soir » en trois questions, sur téléphone** (F21 livrée, lot 2 ; rien de poussé) : combien on est, combien de temps, quelle ambiance. Il rend trois jeux. `/recommander` reste le mode expert.
- [x] **Alléger la fiche d'un jeu** (livrée le 2026-12-15, mergée dans `develop`, rien de poussé) : une barre d'actions (« Je l'ai », « Noter une partie », « Plus d'actions » : mot de l'asso, conseiller, « Je veux bien expliquer »), chaque action en panneau `<dialog>`, blocs lourds repliés (fiche technique, où l'acheter, extensions, qui peut m'expliquer), « Mes envois » hors de la fiche. Branche `refactor/fiche-jeu-actions`, recette 390 px et bureau.
- [x] **Recommandation de groupe** (F24 livrée, lot 4 ; rien de poussé) : chaque invité est décrit par quelques jeux repères, rien n’est stocké. À régler en recette : poids et seuil de « Plaît à tout le monde ».

## 5. Idées cadeaux — *fiche*

- [ ] **Guide cadeau** : « Pour qui ? » (âge, enfant ou adulte, famille ou amis, débutant ou habitué) et un budget. Il propose 3 à 5 jeux, avec la sélection de l'asso en tête.
- [ ] **Liste « envie d'essayer »**, avec une alerte quand le jeu arrive dans la ludothèque de l'asso ou sera présent à une soirée.

## 6. Sélections de l'asso — *fiche*

- [ ] **Listes éditées en admin** : « Pour débuter », « À 2 », « Grandes tablées », « Coups de cœur des animateurs », « Cadeaux de Noël ».

## 7. Scan du code-barres des boîtes — *fiche*

- [x] **Conserver la colonne `EAN`** de l'export MyLudo, aujourd'hui ignorée par l'import, dans une table code-barres → jeu.
- [x] **Boîte inconnue** : un admin la rattache une fois, au premier scan.
- [x] **Lecture dans le navigateur** (F26 livrée, essai sur iPhone et Android à faire) avec une bibliothèque de la famille ZXing, auto-hébergée (CSP, pas de CDN). L'API native est absente de Safari sur iPhone.
- [x] **Au scan**, la fiche s'ouvre : résumé en 30 secondes, vidéo, « ça te plairait ? », jeux similaires dans la ludothèque de l'asso.

## 8. Appli installable — *fiche*

- [ ] **PWA** : manifeste, icônes, installation sur l'écran d'accueil.
- [ ] **Mode hors ligne** pour la soirée : fiches et ludothèque de l'asso consultables sans réseau.

## 9. Ludothèque sans BGG ni MyLudo — *fiche*

Pour les membres qui n'ont ni l'un ni l'autre, comme Ludokase le permet. Existe déjà : la saisie manuelle d'une partie (fiche du jeu, Mes parties) et la liste d'envies (vote « envie d'y jouer »). Manque : la ludothèque ne se remplit aujourd'hui que par import (`/api/library` est en lecture seule).

- [x] **Bouton « Je l'ai » / « Je ne l'ai plus »** sur la fiche et les cartes de jeu : ajout ou retrait dans `user_game`, avec l'origine « saisie à la main ».
- [x] **Vérifier l'import** : savoir si un réimport BGG ou MyLudo remplace toute la ludothèque ou ajoute, et protéger les jeux saisis à la main dans tous les cas.
- [x] **Page « Construire ma ludothèque »** :
  - grille des jeux les plus présents chez les membres, « Lesquels as-tu ? » ;
  - recherche avec ajout en série, sans quitter la page ;
  - scan du code-barres : reporté à la fiche §7 (emplacement prévu).
- [x] **Un seul écran avec le questionnaire par jeux repères (§4)** (F20) : « Je l'ai » remplit la ludothèque, « Je l'ai aimé » remplit le profil.
- [ ] **Option : parties plus complètes**, avec participants (membres ou invités), gagnant et scores, seulement si les membres veulent des statistiques. Les recommandations n'ont besoin que de la note.

## Écarté

- Vitrine publique de la ludothèque : l'accès est réservé aux membres.
- QR codes à coller sur les boîtes : remplacés par le code-barres (§7).
- Fonctions de gestion d'asso à la Ludokase (tournois, JDR, wargame, forum).
