# F05 — Bascule des données du jeu vers les verbes

Statut : validée · Taille : M · Dépend de : F04

## Récit
En tant que système, je veux porter sur chaque jeu ses verbes, ses attributs et ses familles grand public afin de ne plus dépendre des colonnes Engelstein.

## Règles de gestion
- `game` : colonnes `mechanic_families`, `detected_engines`, `primary_engine` remplacées par `action_verbs` (JSON, défaut `'[]'`), `is_solo`, `is_campaign` (booléens) ; `audience_families` vient de F01. Défauts conservés (`'[]'`) : un `NOT NULL` sans défaut casserait un test sans rapport.
- `MechanicFamilyResolver` devient un résolveur de verbes (même rôle, même cache invalidé par l'admin) ; `RecomputeMechanicFamiliesCommand` est renommée et recalcule verbes, attributs et familles grand public pour tous les jeux, par lots.
- L'enrichissement (`GameEnrichmentService`) appelle le nouveau résolveur.
- Migration SQL à la main (`IF NOT EXISTS`), rejouable ; recalcul des jeux existants ; anciennes colonnes retirées **dans la même version** (pas de période double : pas de production).
- Les colonnes ne sont pas dans `catalogue:read` (BG-TCG).
- Accès aux données : `GameRepository`, `AdminGamesController`, `AccountController` cessent de lire les anciennes colonnes.

## Critères d'acceptation
- [ ] Après migration et recalcul, plus aucune référence à `mechanic_families`, `detected_engines` ni `primary_engine` dans le code ni la base
- [ ] Un jeu enrichi reçoit verbes, attributs et familles sans appel supplémentaire
- [ ] La commande de recalcul est rejouable et ne réécrit pas une ligne inchangée
- [ ] Un jeu non enrichi garde `'[]'` et reste dans toutes les listes
- [ ] `make test-db` puis la suite complète passent (jeux de test migrés)
- [ ] `catalogue:read` ne contient aucune nouvelle colonne

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F05-S01 | Nominal | jeu enrichi · enrichissement · verbes, attributs, familles posés | F | |
| F05-S02 | Rejeu | commande deux fois · seconde passe sans écriture | F | |
| F05-S03 | Intégrité | migration sur base existante · aucune valeur NULL, défauts `'[]'` | B | |
| F05-S04 | Erreurs | mécaniques `null` · calcul · liste vide sans exception | U | |
| F05-S05 | Droits | `/api/catalogue/games/{id}` · aucun champ nouveau | F | |
| F05-S06 | États | admin change un verbe · recalcul des jeux concernés | F | |

## Hors périmètre
- Similarité, recommandations, goûts (F06) ; interface (F03).
