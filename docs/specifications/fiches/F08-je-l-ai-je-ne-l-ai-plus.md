# F08 — « Je l'ai » / « Je ne l'ai plus »

Statut : livrée (mergée dans develop le 2026-12-15 ; contrôle final à faire) · Taille : M · Dépend de : F07

## Récit
En tant que membre sans compte BGG ni MyLudo, je veux dire en un geste que je possède un jeu, ou que je ne l'ai plus, depuis sa fiche ou une carte, afin que ma ludothèque et mes recommandations soient justes.

## Règles de gestion
- `PUT /api/library/{gameId}` : ajoute le jeu avec l'origine `manual` ; idempotent (déjà présent : 200, origine inchangée). `DELETE /api/library/{gameId}` : supprime la ligne, quelle que soit son origine ; idempotent (absent : 204). Authentification requise (401 sinon) ; `gameId` inconnu : 404. Aucun appel BGG.
- Chaque ajout ou retrait appelle `UserPreferenceService::recompute`. Le trigger `user_game_sync_auto` répercute sur `game_feedback` sans code supplémentaire.
- **Retrait d'un jeu `bgg` ou `myludo`** : la ligne est supprimée ; un réimport peut la remettre (décision du 2026-12-15). L'interface le dit : « Ce jeu reviendra si tu réimportes ta collection BGG (ou ton export MyLudo). »
- Limitation de débit : 120 écritures par heure et par membre (ajouts et retraits confondus), réponse 429 au-delà ; limiteur déclaré dans `framework.yaml`, sans état porté par un service.
- Bouton sur la fiche et sur les cartes de jeu (`owned` existe déjà dans l'API). Libellés « Je l'ai » (non possédé) et « Je ne l'ai plus » (possédé) ; état annoncé par `aria-pressed` et par le texte, cible ≥ 44 px. Mise à jour immédiate de l'état, retour arrière si l'API échoue, avec message.
- Extensions : même bouton ; une extension peut se posséder sans son jeu de base.
- Le bouton n'apparaît pas pour un visiteur non connecté.

## Critères d'acceptation
- [ ] Un membre ajoute un jeu depuis la fiche, puis depuis une carte ; `owned` passe à vrai partout
- [ ] Le retrait supprime la ligne, quelle que soit l'origine, et le dit pour un jeu importé
- [ ] Ajout et retrait sont idempotents (double clic sans erreur ni doublon)
- [ ] Le profil est recalculé après chaque écriture
- [ ] Le 121ᵉ appel de l'heure reçoit 429, et l'interface l'explique
- [ ] Jeu inconnu : 404 ; non connecté : 401 ; l'écriture ne touche que la ludothèque de l'appelant
- [ ] Aucun appel à BGG pendant ces requêtes

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F08-S01 | Nominal | jeu non possédé · `PUT` · ligne `manual`, `owned` vrai sur fiche et liste | F | `LibraryOwnershipTest::testJeLaiPoseUneLigneManualEtLeJeuEstPossede` |
| F08-S02 | Nominal | jeu possédé · `DELETE` · ligne supprimée, `owned` faux | F | `LibraryOwnershipTest::testJeNeLaiPlusSupprimeLaLigne` |
| F08-S03 | Rejeu | `PUT` deux fois de suite · une seule ligne, origine inchangée | F | `LibraryOwnershipTest::testJeLaiDeuxFoisNeDoublePasEtGardeLOrigine` |
| F08-S04 | Rejeu | `DELETE` d'un jeu absent · 204, rien ne casse | F | `LibraryOwnershipTest::testJeNeLaiPlusSurUnJeuAbsentRepond204` |
| F08-S05 | États | jeu `bgg` · `DELETE` · supprimé ; le réimport le remet | F | `LibraryOwnershipTest::testLeRetraitDUnJeuBggEstPossibleEtLeReimportLeRemet` |
| F08-S06 | Erreurs | `gameId` inexistant · 404 | F | `LibraryOwnershipTest::testUnJeuInconnuRepond404` |
| F08-S07 | Droits | anonyme · 401 ; membre A ne peut agir que sur sa ludothèque | F | `LibraryOwnershipTest::testAnonymeRefuseEtChaqueMembreNeToucheQueSaLudotheque` |
| F08-S08 | Abus | 121 écritures en une heure · la dernière reçoit 429 | F | `LibraryOwnershipTest::testLe121eAppelDeLHeureRecoitUn429` |
| F08-S09 | Intégrité | deux `PUT` simultanés · une seule ligne (clé unique) | B | `LibraryOwnershipTest::testDeuxAjoutsSimultanesNeLaissentQuUneLigne` |
| F08-S10 | Nominal | ajout · préférences calculées recalculées | F | `LibraryOwnershipTest::testLesPreferencesSontRecalculeesApresChaqueEcriture` |
| F08-S11 | Interface | bouton sur fiche et carte, 390 px et bureau, clavier, `aria-pressed`, cible ≥ 44 px, échec réseau → retour arrière | UI | `OwnedToggle.test.jsx` (4 tests), `GameCard et OwnedToggle` (2), `GameDetailPage : « Je l’ai »` ; rendu 390 px / bureau non vérifié |
| F08-S12 | Limites | extension sans son jeu de base · ajout possible | F | `LibraryOwnershipTest::testUneExtensionSePossedeSansSonJeuDeBase` |

## Hors périmètre
- Note personnelle à l'ajout (reste celle de la fiche) ; page de construction (F09).
