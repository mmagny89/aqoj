# Backlog — Inscription réservée aux adhérents

Socle : F00, inchangé. Écart avec la bibliothèque : appel serveur à serveur entre deux projets de l'agence (HMAC maison, voir F10), sans équivalent dans `claude/subagent`.

## Lot 1 — Côté edj (rien ne change côté joueur)
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F10 Vérification d'adhésion (dépôt `edj`) | M | — | F11 (contrat figé par la fiche) | livrée (develop) |

## Lot 2 — Côté aqoj
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F11 Inscription réservée aux adhérents | M | F10 | — | livrée (develop) |
| F12 Revérification des adhésions | S | F11 | — | livrée (develop) |

F10 touche un autre dépôt : parallélisable avec F11 (client simulé sur le contrat). F11 puis F12 se suivent (mêmes colonnes de `user`, même migration, même garde d'accès).
