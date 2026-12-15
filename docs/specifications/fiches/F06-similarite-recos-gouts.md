# F06 — Similarité, recommandations et goûts sur les verbes

Statut : livrée (develop), recalage des poids reporté (poids actuels conservés) · Taille : M · Dépend de : F05, F01

## Récit
En tant que membre, je veux des recommandations, des « jeux qui ressemblent » et un « Pourquoi ce jeu ? » de qualité équivalente afin que la simplification ne dégrade pas les conseils.

## Règles de gestion
- Similarité (`RecommendationService::computeSimilarity`) : la part « familles » (30 %) lit les verbes ; un verbe structurant pèse 3 (ouvriers, paquet, moteur, territoires, cartes, enchères), les autres 1. Les mécaniques BGG (15 %), catégories (20 %), complexité, joueurs, durée sont inchangées ; une mesure sans donnée est écartée et les poids rééchelonnés (règle actuelle).
- Profil (`UserPreferenceService::recompute`) et goûts déclarés : portent des verbes et des familles grand public. `declared_families` est **remis à zéro** à la migration (décision du 2026-12-15) ; liste blanche `TASTE_FAMILIES` = les 8 familles grand public (six au plus).
- Préférences calculées : recalculées pour tous les membres.
- « Pourquoi ce jeu ? » (`explainer`) cite des verbes en langage courant.
- Filtres : `families=` accepte les 8 familles grand public ; un filtre `verbs=` accepte les 13 verbes (filtres avancés). Aucun filtre dur nouveau : un jeu sans donnée reste proposé.
- **Recalage** : 10 jeux de référence choisis par Mylène ; on compare les cinq premiers voisins avant/après. Les poids ne sont retouchés qu'avec ce constat.

## Critères d'acceptation
- [ ] Les colonnes `mechanic_families`, `detected_engines`, `primary_engine` n'apparaissent plus dans le code ni la base (retrait reporté de F05) ; ni `HomeRecommendationTest` ni les tests qui les insèrent en SQL ne les utilisent plus
- [ ] Aucun test ni code ne cite une clé Engelstein
- [ ] ~~Sur les 10 jeux de référence, le rapport avant/après est écrit dans la fiche et relu par Mylène~~ : reporté (décision du 2026-12-15), poids actuels conservés
- [ ] Un membre avec goûts remis à zéro voit le démarrage à froid, puis le rappel « déclarer vos goûts »
- [ ] Un goût hors liste blanche est refusé (400)
- [ ] Une famille évitée par trois jeux `played_meh` partageant un verbe est retirée du profil déduit (règle actuelle, transposée)
- [ ] Les recommandations ne filtrent jamais un jeu pour donnée absente

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F06-S01 | Nominal | deux jeux `ouvriers` + `ressources` · similarité · score élevé, raison citant les verbes communs | U | `GameSimilarityTest::testDeuxJeuxOuvriersEtRessourcesSontTresProchesEtLaRaisonCiteLesVerbes`, `…testUnVerbeStructurantPartagePeseTroisFoisUnVerbeOrdinaire` |
| F06-S02 | Limites | un seul jeu avec verbes · similarité · mesure écartée, poids rééchelonnés | U | `GameSimilarityTest::testLaMesureDesVerbesEstEcarteeQuandUnSeulJeuEnA` |
| F06-S03 | Erreurs | `PUT /api/user/taste` avec `worker_placement` · 400 | F | `TasteVerbsTest::testUnGoutHorsListeBlancheEstRefuse`, `HomeRecommendationTest::testLeQuestionnaireRefuseLesValeursInvalides` |
| F06-S04 | Rejeu | `recompute` deux fois · résultat identique | F | `TasteVerbsTest::testLeRecalculEstRejouable` |
| F06-S05 | Droits | goûts d'un autre membre · inaccessibles | F | `TasteVerbsTest::testLesGoutsDUnAutreMembreSontInaccessibles` |
| F06-S06 | États | trois `played_meh` même verbe · verbe retiré du profil déduit, goût déclaré conservé | F | `TasteVerbsTest::testTroisJeuxBofRetirentLeVerbeDuProfilDeduitMaisPasLeGoutDeclare` |
| F06-S07 | Nominal | profil de référence · cinq premiers jeux comparés avant/après | F | `TasteVerbsTest::testLesCinqPremiersVoisinsSeComparentAvantApres` (outil seulement ; recalage réel non fait) |

## Hors périmètre
- Interface (F03), univers (F02).
