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

À faire :
- [ ] **Table de correspondance** des ~100 étiquettes actuelles vers les nouvelles, à valider avant tout code.
- [ ] **Environ 8 familles grand public**, calculées côté serveur à partir des données BGG (poids, joueurs, mécaniques, catégories) : Ambiance, Familial, Coopératif, Duo, Enfants, Enquête, Stratégie, Rapide.
- [ ] **Environ 10 univers au lieu de 56 thèmes** : Fantastique, SF, Histoire, Nature et animaux, Horreur, Enquête et crime, Aventure et pirates, Ville et commerce, Pop culture, Abstrait.
- [ ] **Familles Engelstein en interne** : elles continuent de servir à la similarité et au « Pourquoi ce jeu ? », et ne sont visibles que dans les filtres avancés, repliés.
- [ ] **Dictionnaire en langage courant** : chaque famille traduite en verbes d'action (« poser des tuiles », « gérer ses ressources »). Il sert aussi au résumé en 30 secondes (§3).

## 2. Inscription réservée aux adhérents — authentification, *fiche*, accord requis avant de commencer

Les adhérents sont dans le site de l'asso (dépôt `edj`, entité `Member` avec `number`, en production). Ils n'y ont pas de compte : pas de SSO à prévoir.

Côté edj (dépôt public) :
- [ ] **Vérification serveur à serveur** : on envoie numéro + e-mail d'adhésion, edj répond « à jour jusqu'au … » ou « non ».
- [ ] **Échange signé** par un secret partagé, débit limité, aucune autre donnée renvoyée.
- [ ] **Secret jamais committé** : le dépôt est public.

Côté aqoj :
- [ ] **Inscription par numéro + e-mail**, à la place des codes d'invitation. Un numéro seul se devine.
- [ ] **Ne stocker que** le numéro et la date de fin d'adhésion.
- [ ] **Revérification nocturne** et au renouvellement de saison. Un membre non renouvelé perd l'accès, son compte n'est pas supprimé.

Dans les deux dépôts :
- [ ] **Pages de confidentialité d'aqoj et d'edj** : décrire l'échange.

## 3. Comprendre un jeu sans lire la règle — *fiche*

### Vidéos de règles LudoChrono (Ludovox)
La playlist compte 3 886 vidéos de 2 à 10 minutes, avec environ une nouveauté par jour. Les titres suivent le format « Ludochrono - <titre FR> ».

- [ ] **Clé d'API YouTube Data** (Google Cloud, gratuite), à créer par Mylène et à ranger dans les secrets.
- [ ] **Tâche planifiée** : premier passage complet (≈ 80 unités sur un quota de 10 000 par jour), puis une passe par semaine. Jamais pendant la requête d'un joueur.
- [ ] **Rapprochement** du titre avec `Game.name` (sans accents ni casse) et exclusion des extensions. Les cas douteux partent dans une file admin à départager, comme pour MyLudo.
- [ ] **Sur la fiche** : miniature et bouton lecture. La vidéo YouTube ne se charge qu'au clic (RGPD).
- [ ] **CSP** : autoriser `youtube-nocookie.com` (frame) et `i.ytimg.com` (images).
- [ ] **Page de confidentialité** : la mettre à jour, avec sa date.

### Résumé en 30 secondes, généré
- [ ] **Fiche résumée générée** à partir des données en base, par exemple :
  > *Coopératif · 2 à 4 joueurs (idéal à 3) · 45 min · dès 10 ans · niveau intermédiaire. On y pose des tuiles et on gère ses ressources. Ça plaira si vous avez aimé Azul.*
- [ ] **« Mot de l'asso »** facultatif, écrit à la main seulement pour les coups de cœur.
- [ ] **« Qui peut m'expliquer ? »** : les membres qui possèdent le jeu ou y ont joué.

## 4. « Parfait pour toi » — *fiche*

- [ ] **Questionnaire de goûts par jeux repères** : « Lesquels as-tu aimés ? », avec une douzaine de jeux connus en images, à la place des noms de mécaniques. Il règle aussi le démarrage à froid.
- [ ] **Recommandation signée par l'asso** : un animateur pousse un jeu à un membre ou à une sélection, avec son mot.
- [ ] **Assistant « Ce soir » en trois questions, sur téléphone** : combien on est, combien de temps, quelle ambiance. Il rend trois jeux. `/recommander` reste le mode expert.
- [ ] **Recommandation de groupe** : on coche les présents, l'outil croise leurs goûts, écarte les jeux déjà connus de tous et favorise ceux qu'un présent possède.

## 5. Idées cadeaux — *fiche*

- [ ] **Guide cadeau** : « Pour qui ? » (âge, enfant ou adulte, famille ou amis, débutant ou habitué) et un budget. Il propose 3 à 5 jeux, avec la sélection de l'asso en tête.
- [ ] **Liste « envie d'essayer »**, avec une alerte quand le jeu arrive dans la ludothèque de l'asso ou sera présent à une soirée.

## 6. Sélections de l'asso — *fiche*

- [ ] **Listes éditées en admin** : « Pour débuter », « À 2 », « Grandes tablées », « Coups de cœur des animateurs », « Cadeaux de Noël ».

## 7. Scan du code-barres des boîtes — *fiche*

- [ ] **Conserver la colonne `EAN`** de l'export MyLudo, aujourd'hui ignorée par l'import, dans une table code-barres → jeu.
- [ ] **Boîte inconnue** : un admin la rattache une fois, au premier scan.
- [ ] **Lecture dans le navigateur** avec une bibliothèque de la famille ZXing, auto-hébergée (CSP, pas de CDN). L'API native est absente de Safari sur iPhone.
- [ ] **Au scan**, la fiche s'ouvre : résumé en 30 secondes, vidéo, « ça te plairait ? », jeux similaires dans la ludothèque de l'asso.

## 8. Appli installable — *fiche*

- [ ] **PWA** : manifeste, icônes, installation sur l'écran d'accueil.
- [ ] **Mode hors ligne** pour la soirée : fiches et ludothèque de l'asso consultables sans réseau.

## Écarté

- Vitrine publique de la ludothèque : l'accès est réservé aux membres.
- QR codes à coller sur les boîtes : remplacés par le code-barres (§7).
- Fonctions de gestion d'asso à la Ludokase (tournois, JDR, wargame, forum).
