# F05 — Bascule des données du jeu vers les verbes

Statut : livrée (lot 1, mergée dans develop le 2026-12-15 ; recette de lot faite) · Taille : M · Dépend de : F04 · Réalisée **avec F01** (une seule branche : mêmes colonnes, même migration, même résolveur)

## Récit
En tant que système, je veux porter sur chaque jeu ses verbes, ses attributs et ses familles grand public afin de ne plus dépendre des colonnes Engelstein.

## Règles de gestion
- `game` : colonnes `mechanic_families`, `detected_engines`, `primary_engine` remplacées par `action_verbs` (JSON, défaut `'[]'`), `is_solo`, `is_campaign` (booléens) ; `audience_families` vient de F01. Défauts conservés (`'[]'`) : un `NOT NULL` sans défaut casserait un test sans rapport.
- `MechanicFamilyResolver` devient un résolveur de verbes (même rôle, même cache invalidé par l'admin) ; `RecomputeMechanicFamiliesCommand` est renommée et recalcule verbes, attributs et familles grand public pour tous les jeux, par lots.
- L'enrichissement (`GameEnrichmentService`) appelle le nouveau résolveur.
- Migration SQL à la main (`IF NOT EXISTS`), rejouable ; recalcul des jeux existants ; les anciennes colonnes `mechanic_families`, `detected_engines`, `primary_engine` **restent** jusqu'à F06, qui bascule leurs lecteurs (recommandations, profil, similarité, `GameRepository`) puis les supprime : les retirer ici casserait ces requêtes.
- Les colonnes ne sont pas dans `catalogue:read` (BG-TCG).
- Accès aux données : `AdminGamesController` et `AccountController` lisent les nouvelles colonnes ; `GameRepository`, `UserPreferenceService` et `RecommendationService` suivent avec F06.

## Critères d'acceptation
- [ ] Les nouvelles colonnes (`action_verbs`, `is_solo`, `is_campaign`, `audience_families`) sont posées et recalculées ; le retrait des anciennes colonnes est un critère de F06
- [ ] Un jeu enrichi reçoit verbes, attributs et familles sans appel supplémentaire
- [ ] La commande de recalcul est rejouable et ne réécrit pas une ligne inchangée
- [ ] Un jeu non enrichi garde `'[]'` et reste dans toutes les listes
- [ ] `make test-db` puis la suite complète passent (jeux de test migrés)
- [ ] `catalogue:read` ne contient aucune nouvelle colonne

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F05-S01 | Nominal | jeu enrichi · enrichissement · verbes, attributs, familles posés | F | `TaxonomyBasculeTest::testLEnrichissementPoseVerbesAttributsEtFamilles` |
| F05-S02 | Rejeu | commande deux fois · seconde passe sans écriture | F | `TaxonomyBasculeTest::testLaCommandeRejoueeNeReecritAucuneLigne` |
| F05-S03 | Intégrité | migration sur base existante · aucune valeur NULL, défauts `'[]'` | B | `TaxonomyBasculeTest::testLesColonnesSontNonNullesAvecLeursDefauts` |
| F05-S04 | Erreurs | mécaniques `null` · calcul · liste vide sans exception | U | `AudienceFamiliesTest::testLeResolveurAccepteDesMecaniquesNullSansException` |
| F05-S05 | Droits | `/api/catalogue/games/{id}` · aucun champ nouveau | F | `TaxonomyBasculeTest::testLeCatalogueNExposeAucuneNouvelleColonne` |
| F05-S06 | États | admin change un verbe · recalcul des jeux concernés | F | `TaxonomyBasculeTest::testChangerUnVerbeRecalculeLesJeuxConcernes` |

## Hors périmètre
- Similarité, recommandations, goûts (F06) ; interface (F03).
