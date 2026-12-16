# Backlog — Scan du code-barres des boîtes

Cahier : `cahier-scan-code-barres.md`. Lot 0 : F00, complément scan (réalisé avec le lot 2, qui en a besoin).

**Préalable au lot 1** : un export MyLudo réel, pour fixer le nom et le format de la colonne `EAN`.

## Lot 1 — Apprendre les codes (rien de visible, les imports alimentent la base)
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F25 Table et alimentation par l'import | M | F00 | — | livrée |

## Lot 2 — Scanner et modérer (livrés ensemble : un scan inconnu crée des propositions à traiter)
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F26 Scanner une boîte | M | F25, F00 | F27 | livrée (essai téléphone à faire) |
| F27 Valider en administration | M | F25 | F26 | livrée |

F26 et F27 touchent des écrans et des contrôleurs distincts ; `api.js`, les routes du front, `README.md` et `CHANGELOG` sont communs : fusionner l'une puis l'autre.

## Lot 3 — Scan en série
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F28 Scanner en série | S | F26 | — | livrée (essai téléphone à faire) |
