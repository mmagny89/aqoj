# Cahier des charges — Ludothèque sans BGG ni MyLudo

Statut : validé (2026-12-15) · Source : `TODO.md` §9 · Autres chantiers : leur propre cahier (taxonomie : `cahier-des-charges.md`).

## Problème
La ludothèque d'un membre (`user_game`) ne se remplit que par import : `POST /api/bgg/import` (pseudo BGG) ou `POST /api/myludo/import` (export CSV). `/api/library` est en lecture seule. Un membre qui n'a ni compte BGG ni ludothèque MyLudo n'a aucun moyen de dire « je possède ce jeu », donc :
- ses recommandations ne reposent que sur ses goûts déclarés ;
- « Qui peut m'expliquer ? », « chez un autre membre » et la suite du TODO (§3, §4, §7) ignorent ses jeux.

Existe déjà : la saisie manuelle d'une partie (fiche du jeu, Mes parties) et le vote « envie d'y jouer ».

## Faits constatés dans le code (2026-12-15)
- **Les deux imports sont additifs** : BGG fait `addGame` (jeux déjà présents conservés), MyLudo fait `INSERT … ON CONFLICT DO UPDATE` (la note n'est jamais effacée). Un réimport ne remplace donc pas la ludothèque et ne supprime pas un jeu saisi à la main : l'item « Vérifier l'import » du TODO est tranché.
- **Seule suppression globale** : `DELETE /api/bgg/link` avec `clearLibrary: true` → `UserGameRepository::clearForUser`, qui vide **tout** `user_game`, saisies à la main comprises. À corriger.
- `user_game` n'a pas de colonne d'origine (`user_id`, `game_id`, `bgg_user_rating`). Un trigger (`trg_user_game_sync_auto`) répercute l'ajout ou le retrait sur les avis (`game_feedback`) ; `UserPreferenceService::recompute` doit suivre chaque changement de ludothèque.
- Les listes et la fiche exposent déjà `owned` (par jeu) et la présence chez l'association ou un autre membre.

## Objectifs et critère de réussite
- Un membre sans BGG ni MyLudo construit sa ludothèque **depuis le site seul**, sans quitter la page pour en ajouter plusieurs.
- Un jeu saisi à la main n'est **jamais** supprimé par un import ni par le détachement d'un compte.
- Critère : un compte neuf, sans pseudo BGG, atteint 10 jeux possédés en moins de 3 minutes sur téléphone (390 px), et ses recommandations en tiennent compte.

## Utilisateurs
Membres d'Envie de Jouer (rôles `member` et `vip`). Pas de nouveau rôle ; la ludothèque de l'association reste réservée aux administrateurs.

## Périmètre
- Bouton **« Je l'ai » / « Je ne l'ai plus »** sur la fiche et les cartes de jeu (API : ajout et retrait d'un jeu, idempotents).
- **Origine** de chaque ligne de `user_game` : `bgg`, `myludo` ou `manual`.
- **Protection des saisies à la main** : le détachement BGG avec `clearLibrary` ne retire que les jeux d'origine `bgg` (et `myludo`), jamais `manual`.
- Page **« Construire ma ludothèque »** : grille « Lesquels as-tu ? » (jeux les plus présents chez les membres et dans la ludothèque de l'association), recherche avec ajout en série.
- Recalcul du profil (`UserPreferenceService::recompute`) après chaque ajout ou retrait.
- Mise à jour de l'aide du site, de `PrivacyPage` (si une donnée change), du `README.md`, de `CHANGELOG`, de `app/CLAUDE.md` et `frontend/CLAUDE.md`.

## Hors périmètre
- **Scan du code-barres** : fiche du TODO §7 (dépend de l'EAN de l'export MyLudo). La page prévoit seulement l'emplacement du bouton, sans l'afficher tant que §7 n'existe pas.
- **Écran unique avec le questionnaire par jeux repères** (TODO §4) : à fusionner quand cette fiche existera (« Je l'ai » → ludothèque, « Je l'ai aimé » → profil). Ici, les deux écrans restent séparés.
- **Parties plus complètes** (participants, gagnant, scores) : option du TODO, seulement si les membres demandent des statistiques.
- Import de fichier autre que MyLudo (CSV générique, Ludokase).
- Saisie d'un jeu absent du catalogue : le catalogue BGG (≈ 143 000 jeux) fait foi ; un jeu introuvable se signale à l'administrateur, hors de cette fiche.

## Contraintes
- **Aucun appel à BGG pendant la requête** (invariant du projet) : les jeux proposés viennent de la base ; la recherche utilise `/api/games/search` tel quel (son repli BGG est déjà borné et mis en cache).
- Migration : SQL écrit à la main (`IF NOT EXISTS`), **défaut conservé** pour l'origine (les lignes existantes ne sont ni `NULL` ni perdues) ; rejouer `make test-db` puis la suite complète.
- Mode worker FrankenPHP : aucun état de requête porté par un service.
- Limitation de débit sur l'écriture (ajout en série = rafale légitime ; plafond à fixer, voir « À trancher »).
- Accessibilité : état du bouton (« Je l'ai ») annoncé en texte et par `aria-pressed`, cible ≥ 44 px, jamais seulement une couleur ou une icône.
- Aucune mention d'IA dans commits et PR.

## Données personnelles
Aucune donnée nouvelle de nature différente : la ludothèque d'un membre existe déjà. Ajout d'une colonne technique (origine). L'affichage « les plus présents chez les membres » est un **comptage agrégé**, sans nom de membre (à confirmer, voir ci-dessous).

## À trancher
1. **Retirer un jeu venu d'un import** : si un membre clique « Je ne l'ai plus » sur un jeu d'origine BGG, le prochain réimport le remet (sa collection BGG le contient toujours). Proposition : le retrait supprime la ligne, et la page d'import le dit en une phrase. Alternative : mémoriser le retrait (table d'exclusions), plus lourd.
2. **Source de la grille « Lesquels as-tu ? »** : proposition = d'abord les jeux de la ludothèque de l'association, classés par nombre de membres qui les possèdent, puis les plus présents chez les membres ; chaque membre en voit 24 par page, les jeux déjà possédés sont masqués. À valider : seuil d'anonymat (ne rien afficher d'un jeu possédé par moins de 3 membres ?).
3. **Plafond de débit** de l'ajout : proposition 120 ajouts par heure et par membre.
