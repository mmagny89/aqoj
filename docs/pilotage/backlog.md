# Backlog — Simplifier la taxonomie

## Lot 0 — Socle
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F00 | S | — | — | validée |

## Lot 1 — Modèle de données (rien ne change côté joueur)
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F04 Verbes d'action | M | F00 | F02 | livrée (develop) |
| F02 Univers | S | F00 | F04 | livrée (develop) |
| F05 Bascule des données du jeu | M | F04 | — | livrée (develop) |
| F01 Familles grand public | M | F00, F04 | — | livrée (develop) |

F05 et F01 ont été réalisées ensemble (une branche) ; les anciennes colonnes `mechanic_families`, `detected_engines`, `primary_engine` restent jusqu'à F06, qui les retire.

F04 et F02 touchent des tables et fichiers distincts (`mechanic_mapping` / `theme_mapping`) : parallélisables, mais leurs migrations se jouent **l'une après l'autre**. F05 puis F01 se suivent : mêmes colonnes de `game`, même migration et même résolveur.

## Lot 2 — Recommandations
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F06 Similarité, recos, goûts | M | F05, F01 | — | livrée (develop) ; recalage des poids reporté, poids actuels conservés |

Le recalage des poids sur 10 jeux de référence (revue de Mylène) est reporté à plus tard : l'outil `app:similarity:compare` est prêt.

## Lot 3 — Interface
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F03 Affichage et filtres | M | F01, F02, F04, F06 | — | livrée (develop) |

Préalable à `/realiser` : table de correspondance validée (`taxonomie-correspondance.md` §6).
