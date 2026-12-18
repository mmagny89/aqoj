# Backlog — Noter un jeu

Cahier : `cahier-notation-des-jeux.md`. Lot 0 : F00 (état de départ propre, aucun complément).

## Lot 1 — Les notes en base et dans les goûts (rien de visible)
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F29 Table, note effective, API | M | F00 | — | livrée (develop) |

## Lot 2 — Noter, partout où on joue
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F30 Noter sur la fiche | S | F29 | — | livrée (develop) |
| F31 Noter en déclarant une partie | S | F29, F30 | — | livrée (develop) |

F30 puis F31 se suivent : même composant de note, même `GameDetailPage.jsx`, `api.js`, `README.md` et `CHANGELOG`. F29 se livre seule (la migration se joue avant tout).
