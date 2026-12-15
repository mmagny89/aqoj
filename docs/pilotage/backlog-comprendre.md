# Backlog — Comprendre un jeu sans lire la règle

Socle : F00, inchangé. Écarts avec la bibliothèque : premier appel à une API tierce planifiée (YouTube Data, clé `YOUTUBE_API_KEY`, playlist `LUDOCHRONO_PLAYLIST_ID`, cron `VIDEOS_SYNC_CRON`) et élargissement ciblé de la CSP (`youtube-nocookie.com`, `i.ytimg.com`) : à poser dans `compose*.yml`, `.env.dist` et le workflow.

## Lot 1 — Résumé, animateur, mot de l'asso
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F13 Rôle animateur | S | F00 | F14 | validée |
| F14 Résumé en 30 secondes | M | F00 | F13 | validée |
| F15 Mot de l'asso | S | F13, F14 | — | validée |

F13 (table `user`, sécurité) et F14 (service et fiche) touchent des fichiers distincts. F15 suit : même page de fiche que F14, droits de F13.

## Lot 2 — Vidéos de règles
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F16 Import et rapprochement | M | F00 | — | validée |
| F17 Affichage et file admin | M | F16, F14 | — | validée |

Préalables : clé d'API YouTube (Mylène) et identifiant de la playlist. F16 puis F17 se suivent (même table, migration et planificateur).

## Lot 3 — Qui peut m'expliquer ?
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F18 Qui peut m'expliquer ? | M | F00 | lot 2 (fichiers distincts, sauf `GameDetailPage.jsx` et `GET /api/games/{id}` : à suivre, pas en parallèle de F17) | validée |
