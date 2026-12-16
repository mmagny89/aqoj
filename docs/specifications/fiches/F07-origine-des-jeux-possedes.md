# F07 — Origine des jeux possédés et protection des saisies

Statut : livrée (mergée dans develop le 2026-12-15 ; contrôle final à faire) · Taille : S · Dépend de : F00 (socle de la taxonomie, inchangé : aucun écart nouveau)

## Récit
En tant que membre, je veux que les jeux que j'ai ajoutés moi-même ne disparaissent jamais à cause d'un import ou du détachement de mon compte BGG, afin de ne pas ressaisir ma ludothèque.

## Règles de gestion
- `user_game.origin` : `bgg`, `myludo` ou `manual`. Migration SQL à la main (`IF NOT EXISTS`), colonne `NOT NULL DEFAULT 'bgg'` ; contrainte `CHECK` sur les trois valeurs. Les lignes existantes prennent `bgg` (défaut conservé : aucun `NULL`).
- Import BGG : lignes créées en `bgg`. Import MyLudo (cible `me`) : lignes créées en `myludo`.
- **Un jeu déjà présent garde son origine** : un import ne requalifie jamais une ligne `manual` (ni l'inverse). La note personnelle suit la règle actuelle (jamais effacée).
- `UserGameRepository::clearForUser` ne supprime que les origines `bgg` et `myludo` ; les lignes `manual` restent. `DELETE /api/bgg/link` avec `clearLibrary` rend `removed` (nombre supprimé) et `kept` (nombre de saisies conservées).
- Le profil est recalculé (`UserPreferenceService::recompute`) comme aujourd'hui.
- `origin` n'est pas exposé par `catalogue:read` ni par `/api/games` ; il l'est par `/api/library` (champ `origins`, map gameId → origine) pour F08.

## Critères d'acceptation
- [ ] La migration est rejouable ; aucune ligne existante n'a `origin` nul ; `make test-db` puis la suite complète passent
- [ ] Un import BGG ou MyLudo pose l'origine sur les lignes qu'il crée
- [ ] Un import sur un jeu déjà saisi à la main laisse `manual`
- [ ] `clearLibrary` conserve les lignes `manual` et rend `removed` et `kept`
- [ ] `/api/library` expose `origins` ; `catalogue:read` ne change pas
- [ ] La page de détachement (`AccountPage`) annonce le nombre de jeux saisis à la main conservés

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F07-S01 | Nominal | import MyLudo de 3 jeux · lignes créées · origine `myludo` | F | UserGameOriginTest::testUnImportMyLudoPoseLOrigineMyludo |
| F07-S02 | Nominal | import BGG · lignes créées · origine `bgg` | F | UserGameOriginTest::testUnImportBggPoseLOrigineBgg |
| F07-S03 | Rejeu | jeu `manual` · réimport MyLudo du même jeu · origine reste `manual`, une seule ligne | F | UserGameOriginTest::testUnReimportNeRequalifiePasUneSaisieAlaMain |
| F07-S04 | États | 2 jeux `bgg` et 1 `manual` · détachement avec `clearLibrary` · seul le `manual` reste, `removed`=2, `kept`=1 | F | UserGameOriginTest::testLeDetachementAvecViderLaLudothequeGardeLesSaisies |
| F07-S05 | Intégrité | insertion avec origine `inconnue` · la base refuse (CHECK) | B | UserGameOriginTest::testLaBaseRefuseUneOrigineInconnue |
| F07-S06 | Intégrité | migration sur base existante · aucune origine nulle, défaut `bgg` | B | UserGameOriginTest::testLaColonneEstNonNulleAvecBggPourDefaut |
| F07-S07 | Droits | membre A détache · ludothèque du membre B inchangée | F | UserGameOriginTest::testLeDetachementNeTouchePasLaLudothequeDUnAutreMembre |
| F07-S08 | Données | `catalogue:read` · aucun champ nouveau | F | UserGameOriginTest::testLaLudothequeExposeLesOriginesEtLeCatalogueNon |
| F07-S09 | Interface | détachement · message « N jeux saisis à la main conservés », 390 px et bureau | UI | ImportBggTab.test.jsx « annonce les jeux saisis à la main conservés au détachement » (390 px et bureau : à vérifier à la main) |

## Hors périmètre
- Ajout et retrait manuels (F08) ; page de construction (F09).
