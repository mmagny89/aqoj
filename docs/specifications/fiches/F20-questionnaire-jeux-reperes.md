# F20 — Questionnaire « Lesquels as-tu aimés ? »

Statut : validée · Taille : M · Dépend de : F19, F09 (« Construire ma ludothèque »)

## Récit
En tant que membre sans historique, je veux cocher parmi des jeux connus ceux que j'ai aimés (et ceux que j'ai), afin d'obtenir des recommandations sans connaître le vocabulaire des mécaniques.

## Règles de gestion
- Écran unique : `BuildLibraryPage` reçoit en tête la grille des jeux repères (F19) ; chaque vignette porte **deux bascules indépendantes**, « Je l'ai » et « Je l'ai aimé », étiquetées du nom du jeu.
- « Je l'ai » : `PUT`/`DELETE /api/library/{id}` existants (origine « saisie à la main », F07–F09). « Je l'ai aimé » : `PUT`/`DELETE /api/games/{id}/feedback` avec le verdict `played_liked`, source `user` (existants). Aimer n'ajoute pas à la ludothèque, posséder n'est pas aimer ; aucun nouveau point d'écriture.
- Décocher « Je l'ai aimé » retire le verdict. Un jeu déjà sous un autre verdict du membre (`played_meh`, `not_interested`) s'affiche sans bascule « aimé » active ; cliquer remplace le verdict (comportement existant du `PUT`).
- Après chaque réponse, un compte en direct « N jeux aimés » ; à partir de **3**, un message « Vos recommandations sont prêtes » et un lien vers l'accueil. Aucun minimum pour quitter la page.
- La grille repli de F09 (« Lesquels as-tu ? ») reste dessous, inchangée.
- Si F19 rend une liste vide, la section n'est pas affichée (rien d'autre ne change).
- Points d'entrée : `HistoryInvite` et `TasteInvite` de l'accueil gagnent un lien « Choisir parmi des jeux connus » ; « Ou choisir mes goûts » (familles) reste disponible.
- Effet attendu : après un jeu aimé portant au moins une famille grand public, `home-reco` n'est plus en démarrage à froid.
- « Je l'ai » est soumis au plafond existant de `/api/library` (120 par heure et par membre) ; le retour de goût (`/feedback`) n'a pas de plafond (constaté, décision du 2026-12-15). Un message clair s'affiche si l'API refuse. Une bascule est optimiste et revient à l'état précédent en cas d'échec, avec message.
- `PrivacyPage.jsx` : le questionnaire (« J'ai aimé ») est décrit comme donnée de goût supprimée avec le compte ; date `updated`.

## Critères d'acceptation
- [ ] Cocher « Je l'ai aimé » pose `played_liked` (source `user`) ; décocher le retire
- [ ] Cocher « Je l'ai aimé » n'ajoute rien à `user_game` ; cocher « Je l'ai » ne pose aucun verdict
- [ ] Après un jeu aimé ayant une famille, `home-reco` rend `coldStart: false`
- [ ] À 3 jeux aimés, le message et le lien vers l'accueil apparaissent ; à 2, non
- [ ] Liste F19 vide : section absente, page F09 inchangée
- [ ] Échec d'écriture : la bascule revient en arrière et un message le dit
- [ ] Clavier, libellés « Je l'ai aimé — <nom du jeu> », cibles ≥ 44 px, 390 px sans débordement horizontal
- [ ] Confidentialité mise à jour avec sa date

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F20-S01 | Nominal | grille de 12 · « aimé » sur 3 jeux · 3 verdicts `played_liked`, message de fin | F/UI | `LikedGamesQuestionnaire.test.jsx` (pose et compte) ; `ReferenceQuestionnaireTest`::testAimerPoseLeVerdictEtDecocherLeRetire |
| F20-S02 | États | jeu aimé · décocher · verdict supprimé | F | `ReferenceQuestionnaireTest`::testAimerPoseLeVerdictEtDecocherLeRetire ; `LikedGamesQuestionnaire.test.jsx` |
| F20-S03 | États | jeu `played_meh` · « aimé » · verdict remplacé | F | `ReferenceQuestionnaireTest`::testAimerRemplaceUnAutreVerdict |
| F20-S04 | Nominal | « Je l'ai » seul · aucun verdict ; « aimé » seul · pas dans `user_game` | F | `ReferenceQuestionnaireTest`::testPossederNEstPasAimerEtAimerNAjoutePasALaLudotheque ; `LikedGamesQuestionnaire.test.jsx` |
| F20-S05 | Données | membre sans historique · 1 jeu aimé · `home-reco.coldStart` faux | F | `ReferenceQuestionnaireTest`::testUnJeuAimeAvecUneFamilleSortDuDemarrageAFroid |
| F20-S06 | Limites | liste F19 vide · page · pas de section | UI | `LikedGamesQuestionnaire.test.jsx` (liste vide) |
| F20-S07 | Erreurs | API en échec · clic · retour arrière et message | UI | `LikedGamesQuestionnaire.test.jsx` (retour arrière et message) |
| F20-S08 | Abus | 121 écritures · message du plafond | F/UI | `ReferenceQuestionnaireTest`::testLe121eAjoutALaLudothequeRecoitUn429 (« Je l'ai » seulement ; le retour de goût n'a pas de plafond) ; message : `LikedGamesQuestionnaire.test.jsx` |
| F20-S09 | Interface | 390 px et bureau · clavier, libellés, cibles | UI | `LikedGamesQuestionnaire.test.jsx` (libellés, état) ; cibles 44 px et 390 px : à vérifier à la main |
| F20-S10 | Droits | anonyme · écritures · 401 | F | `ReferenceQuestionnaireTest`::testUnAnonymeNEcritRien |

## Hors périmètre
- Notes chiffrées, « pas aimé » sur la grille (existe sur les cartes), aide à la saisie des parties.
- Modification des poids de similarité.
