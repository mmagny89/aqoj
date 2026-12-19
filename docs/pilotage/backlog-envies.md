# Backlog — Envies à emmener

Cahier : `cahier-envies-a-emmener.md`. Lot 0 : F00 (état de départ propre, aucun complément).

## Lot 1 — Partager mes envies
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F32 Partager mes envies (réglage et API) | M | F00 | — | livrée (develop) |

## Lot 2 — À emmener
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F33 « À emmener » | M | F32 | — | livrée (develop) |

F32 puis F33 se suivent : F33 lit `wish_sharing` (migration de F32) et partage `api.js`, le menu et `PrivacyPage.jsx`. F32 se livre seule : sans F33 le réglage existe mais rien n'est encore lisible, d'où l'ordre de merge.
