# TODO — À quoi on joue ?

Feuille de route issue de l'audit du 2026-12-15, mise à jour le 2026-12-19.

**Cible** : les membres de l'association Envie de Jouer, des consommateurs de jeux qui cherchent des conseils, des explications de règles et des idées (« ça, ce serait parfait pour toi », « super cadeau de Noël »). Il ne s'agit pas de concurrencer Ludokase : la gestion d'asso (tournois, JDR, wargame) reste hors périmètre.

Chaque chantier marqué *fiche* passe par `/specifier` avant le code (`rules/conduite-projet.md`). Détail du livré : `docs/pilotage/` (backlogs, décisions) et `docs/specifications/fiches/`.

| § | Chantier | État |
|---|---|---|
| 0 | Mise en ligne et essai par les membres | **à faire, bloque le reste** |
| 1 | Taxonomie simplifiée | livré |
| 2 | Inscription réservée aux adhérents | livré, reste la mise en service |
| 3 | Comprendre un jeu sans lire la règle | livré, reste la file des vidéos |
| 4 | « Parfait pour toi » | livré, reste un réglage en recette |
| 5 | Idées cadeaux | à faire |
| 6 | Sélections de l'asso | à faire |
| 7 | Scan du code-barres | livré, reste l'essai sur téléphone |
| 8 | Appli installable | à faire |
| 9 | Ludothèque sans BGG ni MyLudo | livré, une option ouverte |
| 10 | Noter un jeu | livré |

## 0. Mise en ligne et essai par les membres

- [ ] **Intégrer `develop` dans `main`** (`make merger`) : `main` s'arrête au 2026-12-16, il lui manque la notation des jeux (§10), la refonte des fiches et des cartes, l'accueil, le partage des envies et l'anti-robot ; puis tagger la version (skill `release`).
- [ ] **Préproduction en ligne** : suivre la « Liste de mise en service » de `README.docker.md` (serveur, Traefik, clone, secrets, premier déploiement), puis poser `DEPLOIEMENT_STAGING=oui`. Production ensuite, `DEPLOIEMENT_PROD=oui` en dernier.
- [ ] **Poser les variables sur les serveurs** : `ALTCHA_HMAC_SECRET` (**obligatoire**, sinon connexion et inscription sont refusées), `PUBLIC_URL`, `MAILER_DSN`, `ALERT_EMAIL`, `EDJ_URL` et `AQOJ_PARTAGE_SECRET` (§2), `YOUTUBE_API_KEY`, `LUDOCHRONO_PLAYLIST_ID` (§3) ; horaires `BGG_*_CRON` décalés en préproduction.
- [ ] **Pages légales** : valeurs par défaut de `frontend/src/legal.js` gardées pour l'instant (décision du 2026-12-19) ; les `VITE_*` n'atteignent pas l'image de production. À relire avant l'ouverture aux membres.
- [ ] **Sauvegarde** : `BACKUP_REMOTE` et ligne de crontab pour `outils/sauvegarder.sh`, puis une restauration d'essai (`outils/tester-restauration.sh`) avant d'ouvrir aux membres.
- [ ] **Scan sur téléphone** : l'essai se fait en HTTPS réel, donc dès la préproduction (§7).
- [ ] **Faire tester par 5 à 10 membres** et recueillir leurs retours, surtout sur la taxonomie et le vocabulaire.

## 1. Taxonomie simplifiée — livré (F01 à F06)

- [x] **8 genres et 10 univers** à la place d'une centaine d'étiquettes, calculés côté serveur.
- [x] **Modèle Engelstein supprimé**, remplacé par 13 verbes d'action, visibles dans les filtres avancés repliés.
- [ ] **Facultatif : recaler les poids de la similarité** sur 10 jeux de référence choisis avec Mylène (F06). L'outil `app:similarity:compare` est prêt ; les poids actuels (30/20/15/15/10/10) restent en service.

## 2. Inscription réservée aux adhérents — livré (F10 à F12)

- [x] **Côté edj (F10)** : vérification signée de serveur à serveur, dans `edj/develop`.
- [x] **Côté aqoj (F11)** : inscription par numéro + e-mail d'adhésion, rattachement des comptes existants, codes d'invitation conservés avec dispense. Seuls le numéro et la date de fin sont stockés.
- [x] **Revérification nocturne (F12)** : 7 jours de tolérance, compte conservé.
- [x] **Pages de confidentialité** d'aqoj et d'edj, et essai réel aqoj → edj en local.

Reste, avant la mise en service :
- [ ] **Pousser `edj/develop`** (4 commits en attente, dont F10), puis le mettre en production. Côté aqoj, c'est poussé.
- [ ] **Vérifier sur le serveur d'edj** que Traefik et FrankenPHP routent `/api/aqoj/*` et transmettent l'IP cliente (sinon le plafond par IP porte sur celle du proxy).
- [ ] **Faire relire** l'article de confidentialité d'edj par le bureau.
- [ ] **Parcours complet par l'application** avec un vrai certificat (l'essai local a contourné le TLS).
- [ ] **Membres sans e-mail** (famille, mineurs) : ils ne peuvent pas s'inscrire seuls ; prévoir la création de compte par un animateur (fiche à écrire si besoin).
- [ ] **Facultatif** : le 429 d'edj est traité comme une panne ; verrou d'inscription d'un numéro après 30 échecs (un tiers peut le provoquer) ; course sur l'e-mail confondue avec un numéro pris.

## 3. Comprendre un jeu sans lire la règle — livré (F13 à F18)

- [x] **Vidéos LudoChrono** (F16, F17) : passe hebdomadaire, rapprochement automatique, file admin, vidéo chargée au clic.
- [x] **Résumé en 30 secondes** généré (F14) et **mot de l'asso** facultatif (F15, rôle animateur F13).
- [x] **« Qui peut m'expliquer ? »** (F18) : liste des volontaires sur la fiche.
- [ ] **Traiter les 1 849 vidéos en attente** (2 012 rattachées) : regarder d'abord un échantillon pour savoir si le rapprochement peut être amélioré, avant de rattacher à la main.

## 4. « Parfait pour toi » — livré (F19, F20, F22 à F24)

- [x] **Questionnaire « Lesquels as-tu aimés ? »** par jeux repères (F19, F20).
- [x] **Recommandation signée par l'asso** (F22, F23).
- [x] **Recommandation de groupe** (F24) : « On joue à plusieurs ? » dans `/recommander`, invités décrits par des jeux repères ou membres de la plateforme.
- [x] **Fiche d'un jeu allégée** et accueil sans filtre.
- [ ] **Régler en recette** les coefficients du groupe (0,6 / 0,4) et le seuil de « Plaît à tout le monde » (passé de 25 à 50).

L'assistant « Ce soir » (F21) a été livré puis supprimé le 2026-12-18, remplacé par la recommandation de groupe.

## 5. Idées cadeaux — *fiche*

- [ ] **Guide cadeau** : « Pour qui ? » (âge, enfant ou adulte, famille ou amis, débutant ou habitué) et un budget. Il propose 3 à 5 jeux, avec la sélection de l'asso en tête.
- [ ] **Alerte sur les envies** : prévenir quand un jeu voulu arrive dans la ludothèque de l'asso ou sera présent à une soirée. La liste d'envies existe déjà (vote « envie d'y jouer »), il ne manque que l'alerte.

## 6. Sélections de l'asso — *fiche*

- [ ] **Listes éditées en admin** : « Pour débuter », « À 2 », « Grandes tablées », « Coups de cœur des animateurs », « Cadeaux de Noël ».

## 7. Scan du code-barres des boîtes — livré (F25 à F28)

- [x] **Codes appris par l'import MyLudo** (colonne `EAN`, F25).
- [x] **Scanner une boîte** (F26), à la caméra ou en saisissant les chiffres : la fiche du jeu s'ouvre.
- [x] **Boîte inconnue** : le membre propose le jeu, l'administration valide (F27).
- [x] **Scanner en série** pour remplir sa ludothèque (F28).
- [ ] **Essai réel sur iPhone (Safari) et Android (Chrome)** : ouverture de la caméra en HTTPS, lecture d'une boîte, puis 10 boîtes en moins de 3 minutes.
- [ ] **Facultatif : GameUPC en repli** pour les codes inconnus (API code-barres → identifiant BGG) : tester d'abord sa couverture sur quelques boîtes françaises et demander les conditions d'accès.

## 8. Appli installable — *fiche*

- [ ] **PWA** : manifeste, icônes, installation sur l'écran d'accueil.
- [ ] **Mode hors ligne** pour la soirée : fiches et ludothèque de l'asso consultables sans réseau.

## 9. Ludothèque sans BGG ni MyLudo — livré (F07 à F09)

- [x] **Ajouter ou retirer un jeu** depuis la fiche et les cartes, saisies protégées des réimports (F07, F08).
- [x] **« Construire ma ludothèque »** : grille, recherche avec ajout en série, scan (F09, F28).
- [ ] **Option : parties plus complètes** (*fiche*), avec participants (membres ou invités), gagnant et scores, seulement si les membres veulent des statistiques. Les recommandations n'ont besoin que de la note.

## 10. Noter un jeu — livré (F29 à F31)

- [x] **« Ma note »** en étoiles sur la fiche, par demi-point, jeu possédé ou non ; elle prime sur la note importée et compte dans les goûts (F29, F30).
- [x] **Noter en déclarant une partie** (F31).
- [x] **Note de l'association** sur la fiche, à partir de 3 votants.

## Écarté

- Vitrine publique de la ludothèque : l'accès est réservé aux membres.
- QR codes à coller sur les boîtes : remplacés par le code-barres (§7).
- Assistant « Ce soir » : remplacé par la recommandation de groupe (§4).
- Fonctions de gestion d'asso à la Ludokase (tournois, JDR, wargame, forum).
