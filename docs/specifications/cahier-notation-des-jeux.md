# Cahier des charges — Noter un jeu depuis la plateforme

Statut : validé (2026-12-18) · Fiches F29 à F31 · Backlog : `pilotage/backlog-notes.md`.

## Problème
La plateforme ne sait lire que la « Note personnelle » (sur 10) importée de MyLudo ou de BGG. Un membre ne peut ni noter un jeu qu'il vient de découvrir, ni corriger une note importée. En déclarant une partie, seul l'avis sur la partie (👍/👎) existe : rien ne dit ce que le membre pense du **jeu**.

## Faits constatés dans le code (2026-12-18)
- La note importée est `user_game.bgg_user_rating` (flottant, de 0 exclu à 10), lue par `UserGameRepository::getBggUserRatings`, `UserPreferenceService` (≥ 6 pèse positivement, < 5 ne compte pas), `RecommendationService`, `GameRepository` et `ContextFilters` (« déjà joué » = jeu possédé et noté), `AccountController` (export) et `AdminStatsController`.
- `user_game` ne contient que les jeux de la ludothèque : on ne peut y noter un jeu non possédé.
- `game_session.rating` vaut 5 (aimé) ou 1 (pas aimé) et qualifie **la partie**. `SessionController` et `PlaysParser` (import des parties MyLudo) l'écrivent ; les goûts s'en servent (partie aimée = 2 points).
- La fiche d'un jeu affiche `bggUserRating` en lecture seule (`GameDetailPage.jsx`). Le formulaire de partie existe sur la fiche et dans « Mes parties ».

## Objectifs et critère de réussite
- Un membre note un jeu de 1 à 10 depuis sa fiche, et peut changer sa note ou la supprimer s'il s'est trompé.
- En déclarant une partie, il note aussi le jeu s'il ne l'a pas encore noté, et donne son avis sur la partie.
- Critère : une note posée sur une fiche est retrouvée, identique, sur la fiche, dans le formulaire de partie et dans les goûts (recommandations).

## Utilisateurs
Membres (`member`, `vip`) : noter, changer sa note. Anonymes : rien. Administrateurs : aucun droit particulier.

## Périmètre
- Note d'un jeu : **de 1 à 10 par demi-point** (7, 7,5, 8…), une par membre et par jeu, **privée**.
- Un jeu peut être noté **sans être dans la ludothèque**.
- Table `game_rating` ; une note saisie ici **prime** sur la note importée (MyLudo ou BGG) du même jeu ; sans note saisie, la note importée s'applique (« note effective »).
- Fiche d'un jeu : afficher la note effective, la poser, la changer, la supprimer (retour à la note importée s'il y en a une, sinon « Pas encore noté »).
- Formulaire de partie (fiche et « Mes parties ») : champ « Note du jeu » **seulement si le jeu n'a pas de note effective** ; l'avis 👍/👎 sur la partie reste distinct et inchangé.
- Les goûts et recommandations lisent la note effective, jeu possédé ou non.
- `README.md`, `CHANGELOG`, aide du site, `PrivacyPage`, `app/CLAUDE.md`, `frontend/CLAUDE.md`.

## Hors périmètre
- Moyenne ou classement communautaire ; note visible d'autres membres.
- Envoi de la note vers BGG ou MyLudo (aucun appel externe, voir `CLAUDE.md` § Invariants).
- Modifier la note du jeu depuis une partie déjà notée, ou convertir 👍/👎 en note.
- Réécrire l'avis de partie ou l'import des parties MyLudo.

## Contraintes
- Migration SQL écrite à la main (`IF NOT EXISTS`) ; contrainte de base `CHECK` de 1 à 10 et multiple de 0,5.
- Aucun appel externe ; ne rien changer à `user_game.bgg_user_rating` (la note importée reste intacte, rejouer un import ne l'écrase pas).
- Écritures bornées par le même plafond que la ludothèque manuelle (120 par heure et par membre, F07).
- Saisie en **10 étoiles sur deux rangées de 5, demi-étoiles comprises** (choix du 2026-12-18) : le 7,5/10 reste possible ; une étoile fait au moins 44 px, la demi-valeur s'obtient par un second toucher sur l'étoile choisie.
- Accessibilité : note posée au clavier, valeur annoncée en texte (« 7 sur 10 »), cibles ≥ 44 px, utilisable à 390 px.

## Données personnelles
Nouveau : la note d'un membre sur un jeu (donnée liée au compte, jamais publique). Supprimée avec le compte (`ON DELETE CASCADE`) et exportée avec ses données (`AccountController`). `PrivacyPage` à mettre à jour, avec sa date.

## Décisions (2026-12-18, Mylène)
1. Même note que MyLudo : **sur 10**, par **demi-point** (7,5 possible) ; les décimales plus fines ne se saisissent pas.
2. Jeu non possédé notable : **oui**.
3. Partie : on **note le jeu s'il ne l'est pas déjà** et on donne son avis sur la partie (👍/👎, qui qualifie la partie et non le jeu).
4. Sur la fiche d'un jeu, la note se **change** et se **supprime** (en cas d'erreur).

## À trancher
- Rien de bloquant. Proposé : une note importée avec une décimale plus fine (7,3) s'affiche telle quelle jusqu'à ce que le membre la remplace ; supprimer sa note saisie rend la note importée, si elle existe.
