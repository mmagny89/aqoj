# F02 — Dix univers

Statut : livrée (lot 1, mergée dans develop le 2026-12-15 ; recette de lot faite) · Taille : S · Dépend de : F00

## Récit
En tant que membre, je veux choisir un univers parmi une dizaine (Fantastique, SF, Histoire…) afin de ne pas parcourir 56 thèmes.

## Règles de gestion
- Dix univers (Fantastique, SF, Histoire, Nature et animaux, Horreur, Crime et espionnage, Aventure et pirates, Ville et commerce, Pop culture, Abstrait), regroupement : `taxonomie-correspondance.md` §2 et §3.
- Une seule table admin catégorie BGG → univers, dans `theme_mapping` : les cinq groupes (`universe`, `historical`, `society`, `culture`, `game_type`) disparaissent ; `theme_group` ne vaut plus que l'univers ou `hidden`. L'admin ne voit plus que 10 univers + « masqué ».
- Un jeu peut porter plusieurs univers ; dédoublonnés à l'affichage.
- Un filtre par univers retrouve tout jeu dont **une** catégorie y est rattachée.
- Libellés en texte ; l'emoji est décoratif (`aria-hidden`).

## Critères d'acceptation
- [ ] Les 82 catégories actuelles ont un univers ou le groupe `hidden` (aucune orpheline)
- [ ] `GET /api/theme-mappings` rend dix univers, pas 56 thèmes ni 26 types
- [ ] Le filtre « Histoire » retrouve un jeu catégorisé Korean War
- [ ] Une catégorie BGG inconnue (nouvelle) n'est pas affichée et ne casse rien
- [ ] L'admin peut déplacer une catégorie d'un univers à l'autre sans code
- [ ] Migration rejouable

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F02-S01 | Nominal | jeu *Korean War* · filtre Histoire · jeu trouvé | F | UniversTest::testLeFiltreHistoireRetrouveUnJeuKoreanWar ; RecommendationPage.test (filtre par univers) |
| F02-S02 | Limites | jeu avec 3 catégories du même univers · fiche · un seul libellé | U | UniversTest::testTroisCategoriesDuMemeUniversDonnentUnSeulLibelle |
| F02-S03 | Erreurs | catégorie absente de `theme_mapping` · fiche · ignorée | U | UniversTest::testUneCategorieInconnueOuMasqueeEstIgnoree |
| F02-S04 | Droits | `PUT` admin sur un mapping · joueur 403, anonyme 401 | F | UniversTest::testLaTableAdminEstReserveeAUnAdmin |
| F02-S05 | Intégrité | migration · aucune ligne sans univers ni `hidden` | B | UniversTest::testChaqueCategorieAUnUniversOuEstMasquee, testUnGroupeHorsListeEstRefuseParLaBase |
| F02-S06 | Interface | 390 px et bureau · filtres d'univers sans débordement, cibles ≥ 44 px | UI | |

## Hors périmètre
- Familles (F01), affichage global (F03).
