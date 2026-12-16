# Cahier des charges — Simplifier la taxonomie

Statut : validé (révisé : Engelstein supprimé) · Source : `TODO.md` §1 (audit du 2026-12-15) · Les autres chantiers du TODO ont leur propre cahier.

## Problème
Le joueur voit une centaine d'étiquettes dans trois systèmes qui se recoupent : 18 familles de mécaniques au vocabulaire de spécialiste (Engelstein), 56 thèmes (dont Guerre de Corée, Révolution américaine) et 26 types qui mélangent mécaniques, publics et formats. Doublons constatés : contrôle de territoire / de zone, temps réel, adresse.

En base (`theme_mapping`, 82 catégories BGG) : 14 « univers », 19 « historiques », 17 « société », 6 « culture » et 26 « types ». Le TODO parle de 56 thèmes : c'est la somme des quatre premiers groupes (56), les 26 types en plus.

## Objectifs et critère de réussite
- Le joueur ne voit plus que **8 familles grand public** et **10 univers** ; **13 verbes d'action** (« poser des tuiles », « gérer ses ressources ») ne sont visibles que dans les filtres avancés, repliés.
- **Le modèle Engelstein (18 familles) disparaît**, pour le joueur comme pour l'admin : une table de mécaniques BGG brutes → verbes, une table de catégories BGG → univers. On reclasse depuis la donnée BGG brute.
- Les recommandations et la similarité sont **calées** sur les verbes. Le recalage des poids sur 10 jeux de référence (cinq premiers voisins plausibles, revue de Mylène) est reporté : les poids actuels restent.
- Critère : chaque étiquette actuelle a une destination dans `taxonomie-correspondance.md`, validée par Mylène ; la recette (5 à 10 membres, TODO §0) ne relève plus de confusion sur le vocabulaire.

## Utilisateurs
Membres d'Envie de Jouer (joueurs occasionnels qui cherchent un conseil). Administrateur : édite les correspondances (`/admin`).

## Périmètre
- Table de correspondance des ~100 étiquettes vers les nouvelles (livrable de cette étape).
- Familles grand public calculées côté serveur, stockées sur la fiche du jeu.
- Univers (10) par regroupement des catégories BGG.
- 13 verbes d'action en remplacement des familles Engelstein : table admin, calcul, similarité, recommandations, goûts, « Pourquoi ce jeu ? ».
- Affichage : fiche, cartes, filtres, formulaire de goûts.
- Les verbes servent aussi au résumé en 30 secondes (TODO §3).

## Hors périmètre
- Le résumé en 30 secondes lui-même (TODO §3).
- Changer la logique des recommandations (seule la source des signaux change).
- Supprimer des données BGG : catégories et mécaniques brutes restent en base.
- Traduction ou renommage des mécaniques BGG.

## Contraintes
- Aucun appel BGG à la requête : tout se calcule à partir de la base (poids, joueurs, durée, âge, mécaniques, catégories, sondage `best_players`).
- Un jeu sans donnée n'est **jamais écarté** : il reste dans les listes, étiqueté « inconnu » (`app/CLAUDE.md`, filtres de contexte). À ce jour 129 738 jeux de base sur 142 852 ont une complexité à 0 (non enrichis) : les règles doivent tenir sans.
- Les goûts déclarés (`user_preference.declared_families`) portent des clés Engelstein : remis à zéro à la bascule (pas de production, décision du 2026-12-15). Les préférences calculées sont recalculées.
- Une quarantaine de fichiers lisent les colonnes Engelstein (`mechanic_families`, `detected_engines`, `primary_engine`), dont une vingtaine de tests : d'où la découpe en F05 et F06.
- Migrations : SQL écrit à la main (`IF NOT EXISTS`), jamais `schema:update`.
- Accessibilité : étiquettes en texte, jamais seulement une couleur ou un emoji.

## Données personnelles
Aucune nouvelle. Les goûts déclarés sont remis à zéro (F06).

## À trancher
Rien d'ouvert : décisions dans `taxonomie-correspondance.md` §5 ; reste à relire le rattachement des mécaniques (§6).
