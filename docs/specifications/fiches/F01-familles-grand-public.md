# F01 — Familles grand public calculées

Statut : livrée (lot 1, mergée dans develop le 2026-12-15 ; recette de lot faite) · Taille : M · Dépend de : F00, F04

## Récit
En tant que membre, je veux voir sur chaque jeu une ou deux familles que je comprends (Ambiance, Coopératif, Duo…) afin de savoir en un coup d'œil s'il convient à ma soirée.

## Règles de gestion
- Huit familles : Enfants, Coopératif, Duo, Enquête, Ambiance, Rapide, Familial, Stratégie. Règles : `taxonomie-correspondance.md` §1.
- Calcul côté serveur uniquement, à partir des données en base, stocké sur `game` (colonne JSON `audience_families`, défaut `'[]'`). Aucun appel BGG.
- Recalculé à l'enrichissement d'un jeu et par la commande de rattrapage de F05.
- Donnée absente = règle non déclenchée ; le jeu n'est jamais écarté d'une liste.
- Ordre fixe de priorité, 3 familles au plus (à trancher n°2).
- La famille Stratégie lit les verbes structurants de F04 (ouvriers, paquet, moteur, territoires).
- Exposées par `GET /api/games*` ; ajouter la colonne **n'entre pas** dans le groupe `catalogue:read` (BG-TCG).

## Critères d'acceptation
- [ ] Un jeu avec *Cooperative Game* porte « Coopératif » ; avec *Semi-Cooperative Game* seul, non
- [ ] Un jeu au verbe `moteur` ou `ouvriers` porte « Stratégie »
- [ ] Un jeu à 2 joueurs maximum porte « Duo »
- [ ] Un jeu *Children's Game* ou d'âge minimum ≤ 6 porte « Enfants »
- [ ] Un jeu de 25 min porte « Rapide » ; un jeu de durée 0 ne le porte pas et reste listé
- [ ] Un jeu non enrichi (poids 0, durée 0, mécaniques `[]`) a `audience_families = []` et reste dans toutes les listes
- [ ] Deux calculs successifs donnent le même résultat (idempotent)
- [ ] Un filtre `families=` (côté recommandations et recherche) accepte les nouvelles clés
- [ ] La migration est rejouable, garde le défaut `'[]'`, et ne casse pas `doctrine:schema:validate` au-delà de l'écart ancien connu
- [ ] `catalogue:read` n'expose pas la nouvelle colonne

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F01-S01 | Nominal | un jeu coopératif de 45 min, complexité 2 · calcul · Coopératif, Rapide absent, Familial présent | U | `AudienceFamiliesTest::testUnJeuCooperatifDe45MinutesEstCooperatifEtFamilialPasRapide` |
| F01-S02 | Limites | durée 30 puis 31 · calcul · Rapide à 30 seulement | U | `AudienceFamiliesTest::testRapideA30MinutesSeulement` |
| F01-S03 | Limites | complexité 2,5 puis 2,6 · calcul · Familial à 2,5 seulement | U | `AudienceFamiliesTest::testFamilialA25SeulementEtSansDonneeDePoids` |
| F01-S04 | Erreurs | mécaniques `null` ou `[]`, tout à 0 · calcul · liste vide, aucune exception | U | `AudienceFamiliesTest::testUnJeuNonEnrichiNAAucuneFamille` |
| F01-S05 | Rejeu | commande lancée deux fois · état identique, aucune écriture inutile | F | `TaxonomyBasculeTest::testLaCommandeRejoueeNeReecritAucuneLigne` |
| F01-S06 | Intégrité | migration sur base existante · colonne `'[]'` non nulle partout | B | `TaxonomyBasculeTest::testLesColonnesSontNonNullesAvecLeursDefauts` |
| F01-S07 | Droits | `/api/catalogue/games/{id}` · pas de `audience_families` | F | `TaxonomyBasculeTest::testLeCatalogueNExposeAucuneNouvelleColonne` |
| F01-S08 | États | un jeu enrichi après coup · familles recalculées | F | `TaxonomyBasculeTest::testUnJeuEnrichiApresCoupVoitSesFamillesRecalculees` |

## Hors périmètre
- Affichage (F03), dictionnaire (F04), univers (F02).
