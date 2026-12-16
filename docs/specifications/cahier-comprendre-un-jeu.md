# Cahier des charges — Comprendre un jeu sans lire la règle

Statut : validé (2026-12-15), fiches F13 à F18 validées · Source : `TODO.md` §3 · Autres chantiers : leur propre cahier (taxonomie : `cahier-des-charges.md`, ludothèque : `cahier-ludotheque-manuelle.md`, adhésion : fiches F10 à F12).

## Problème
Un membre qui ouvre la fiche d'un jeu voit des chiffres (joueurs, durée, complexité BGG, verbes) et une description traduite, mais ne sait toujours pas **à quoi ça ressemble de jouer** ni **qui pourrait lui expliquer**. Les règles sont longues à lire ; les vidéos de règles existent (LudoChrono, ~3 900 vidéos de 2 à 10 min) mais ne sont pas reliées aux fiches.

## Objectifs et critère de réussite
- Chaque fiche affiche un **résumé en une phrase ou deux**, lisible en 30 secondes, produit à partir des données en base.
- Quand une vidéo de règle LudoChrono existe, la fiche la propose, **sans charger YouTube avant le clic**.
- Un membre voit **qui, parmi les volontaires, peut lui expliquer** le jeu.
- Un animateur peut ajouter **un mot de l'asso** sur un jeu coup de cœur.
- Critère : en recette (TODO §0, 5 à 10 membres), un membre qui ne connaît pas le jeu dit s'il lui plaira, sans lire la règle ni quitter la fiche.

## Utilisateurs et rôles
- **Membre** (adhérent) : lit résumé, vidéo, mot de l'asso ; se déclare volontaire pour expliquer un jeu qu'il possède.
- **Animateur** (nouveau, drapeau `is_animator`, posé par `app:user:animator <e-mail> [--revoke]`) : écrit le mot de l'asso. N'ouvre **pas** `/api/admin`.
- **Administrateur** : tout ce que fait l'animateur, plus la file de rapprochement des vidéos et le détachement d'une vidéo.

## Périmètre
Trois lots, dans cet ordre (un lot livrable seul) :
1. **Résumé en 30 secondes** généré par gabarit déterministe (aucune IA, aucun appel externe) + **rôle animateur** + **mot de l'asso**.
2. **Vidéos de règles LudoChrono** : import planifié (YouTube Data API), rapprochement avec `Game`, file admin, miniature et lecture au clic.
3. **« Qui peut m'expliquer ? »** : volontaires parmi les membres qui possèdent le jeu, sur opt-in explicite.

## Décisions de cadrage (2026-12-15)
- **Résumé** : gabarit PHP à partir de `Game` (familles grand public, joueurs et `bestPlayers`, durée, `minAge`, niveau tiré de `complexity`, verbes d'action via `ActionVerbs::summary`). Une donnée absente retire son morceau ; jamais d'invention. Un jeu sans aucune donnée exploitable n'affiche pas de résumé (il n'est jamais écarté d'une liste).
- **Phrase finale « Ça plaira si vous avez aimé X »** : X est un jeu **aimé du membre** et proche du jeu courant (similarité F06) ; sans match ou hors connexion, un jeu proche très connu. Seule cette phrase dépend du membre ; le reste du résumé est identique pour tous.
- **Mot de l'asso** : animateurs et admins, texte brut, 280 caractères au plus, un par jeu, affiché sous le résumé avec la mention « Le mot de l'asso ». Absent = rien d'affiché.
- **Vidéos** : rapprochement automatique si le titre normalisé (sans accents ni casse, sans le préfixe « Ludochrono - ») égale le nom d'**un seul** jeu de base (hors extension) ; zéro ou plusieurs candidats = file admin à départager, comme pour MyLudo. **Une vidéo par jeu, la plus récente** ; l'admin peut détacher ou corriger.
- **Qui peut m'expliquer** : opt-in par jeu possédé, case décochée par défaut ; seuls les volontaires apparaissent, sous le nom qu'ils saisissent en cochant (le compte n'a pas de pseudo).

## Hors périmètre
- Générer le résumé par un modèle de langage.
- Héberger, copier ou télécharger les vidéos (lecture YouTube seulement).
- Plusieurs vidéos par jeu, sous-titres, chapitres.
- Messagerie entre membres, prise de rendez-vous : « Qui peut m'expliquer ? » affiche des volontaires, rien de plus.
- Recommandation signée par l'asso (TODO §4) : le rôle animateur la prépare, la fiche vient plus tard.
- Scan du code-barres (TODO §7), qui réutilisera résumé et vidéo.

## Contraintes
- **Aucun appel externe pendant une requête de lecture** (invariant `CLAUDE.md`) : la YouTube Data API n'est appelée que par le planificateur, via un seul service, avec un verrou, jamais pour un joueur.
- Clé d'API YouTube Data (Google Cloud, gratuite) : créée par Mylène, rangée dans les secrets (jamais committée, `.env` non versionné). Premier passage complet ≈ 80 unités sur 10 000 par jour, puis une passe par semaine (chiffres du TODO, **à revérifier à la réalisation**).
- **CSP** (`docker/php/Caddyfile`, ligne `Content-Security-Policy`) : ajouter `youtube-nocookie.com` en `frame-src` et `i.ytimg.com` en `img-src`, **et** `frontend/vite.config.js` si la route y passe. Rien d'autre ne s'élargit.
- **RGPD** : aucune requête vers YouTube avant le clic (miniature servie par `i.ytimg.com` : à arbitrer, voir « À trancher »). `PrivacyPage.jsx` mise à jour avec sa date (YouTube, volontaires visibles).
- Un jeu non enrichi (129 738 jeux de base sur 142 852 ont une complexité à 0) : le résumé tient sans niveau ni durée.
- Migrations : SQL écrit à la main (`IF NOT EXISTS`), jamais `schema:update`.
- Accessibilité : le résumé est du texte ; le bouton de lecture a un nom accessible, l'iframe un titre ; cibles tactiles ≥ 44 px, vérification à 390 px.
- Mode worker FrankenPHP : aucun état de requête dans une propriété de service.

## Données personnelles
- Nouvelle : le **volontariat** (membre × jeu possédé), visible des autres membres sous un nom saisi par le volontaire. Base légale : consentement, retirable en un clic ; supprimé avec la ludothèque ou le compte.
- Le drapeau animateur est une donnée de gestion, non affichée aux membres.
- Rien de nouveau dans les journaux : aucun nom affiché ni titre de volontariat journalisé.
- YouTube : tiers qui reçoit l'IP du membre **au clic** seulement (lecture en `youtube-nocookie.com`).

## Données manipulées
`Game` (lecture) · nouvelle table de vidéos (identifiant YouTube, titre, date de publication, `game_id` nul tant que non rapproché, statut du rapprochement) · colonne `game.association_note` (ou table dédiée, à fixer en fiche) · table des volontaires (`user_id`, `game_id`, date) · colonne `user.is_animator`.

## À trancher
- **Seuils du niveau** : validés (Facile ≤ 2, Intermédiaire jusqu'à 3, Expert > 3 ; complexité 0 = aucun).
- **Miniature** : validé, bouton sans image, miniature seulement après le clic.
- **Identifiant de la playlist LudoChrono** : encore à fournir (variable `LUDOCHRONO_PLAYLIST_ID`), avec la clé d'API ; bloque le lot 2 seulement.
- **Prévenir Ludovox** : à l'appréciation de l'asso, hors périmètre technique.
