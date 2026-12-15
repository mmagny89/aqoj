# F23 — Recommandation signée : réception

Statut : livrée (mergée dans develop le 2026-12-15 ; contrôles complets verts) · Taille : S · Dépend de : F22

## Récit
En tant que membre, je veux voir sur mon accueil les jeux que l'asso me conseille, avec le mot de l'animateur, et pouvoir les écarter.

## Règles de gestion
- Table `recommendation_dismissal` (`recommendation_id` FK `ON DELETE CASCADE`, `user_id` FK `ON DELETE CASCADE`, clé unique des deux). Migration à la main.
- `GET /api/user/recommendations` rend, pour le membre connecté, les recommandations **actives** : non expirées, adressées à lui ou à tous, **non écartées**, dont il n'est pas l'auteur, et dont le jeu n'est pas écarté par un de ses verdicts (`not_interested`, `played_meh`). Champs : carte du jeu, `authorName`, `note`, `createdAt`, `id`. Jamais l'identifiant de l'auteur, ni la cible (« à moi » ou « à tous »). Cinq au plus, la plus récente d'abord ; un même jeu n'apparaît qu'une fois (la plus récente l'emporte).
- `PUT /api/user/recommendations/{id}/dismiss` écarte (204, idempotent) ; une recommandation qui ne le concerne pas : 404 ; 120 écritures par heure et par membre.
- Un membre arrivé après l'envoi d'une recommandation « tous » la voit jusqu'à expiration.
- Accueil : première rangée « L'asso vous conseille », absente si vide. Chaque carte porte la signature « Conseillé par <prénom> » et le mot sous la carte, plus un bouton « Écarter » (44 px). Un jeu déjà montré dans cette rangée n'est pas répété dans les suivantes (dédoublonnage de `HomePage`).
- Un retour sur le jeu (`FeedbackButtons`) reste disponible ; « Pas intéressé » retire aussi la recommandation de la liste.
- Aucun contact, aucune réponse à l'animateur.

## Critères d'acceptation
- [ ] Une recommandation adressée au membre apparaît avec son mot et la signature
- [ ] Une recommandation adressée à un autre membre n'apparaît jamais ; 404 sur son `dismiss`
- [ ] « Tous » apparaît chez tous, sauf chez son auteur
- [ ] Écartée : disparaît ; le rejeu du `dismiss` rend 204
- [ ] Expirée ou jeu « Pas intéressé » : absente
- [ ] Au plus 5, un seul par jeu
- [ ] La réponse ne contient ni identifiant d'auteur ni cible
- [ ] Rangée absente quand il n'y en a pas ; jeu non répété dans les rangées suivantes
- [ ] 390 px et bureau, bouton « Écarter » au clavier avec libellé contenant le nom du jeu

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F23-S01 | Nominal | envoi à A · A lit · 1 recommandation | F | ReceivedRecommendationTest::testUneRecommandationAdresseeAuMembreApparaitAvecSonMot |
| F23-S02 | Droits | envoi à A · B lit · aucune ; B écarte l'id · 404 | F | ReceivedRecommendationTest::testUneRecommandationPourUnAutreMembreNeSVoitPasEtSonDismissRend404 |
| F23-S03 | Nominal | envoi « tous » · A et B lisent · présente ; l'auteur · absente | F | ReceivedRecommendationTest::testToutesLesRecommandationsTousApparaissentSaufChezLAuteur |
| F23-S04 | États | A écarte · relit · absente ; rejeu · 204 | F | ReceivedRecommendationTest::testEcarteeElleDisparaitEtLeRejeuRend204 |
| F23-S05 | États | expirée ; jeu `not_interested` · absente | F | ReceivedRecommendationTest::testExpireeOuJeuPasInteresseAbsente |
| F23-S06 | Limites | 7 envois · 5 rendus, dernier d'abord ; deux envois du même jeu · un seul | F | ReceivedRecommendationTest::testCinqAuPlusLePlusRecentDAbordEtUnSeulParJeu |
| F23-S07 | Données | réponse JSON · ni auteur ni cible | F | ReceivedRecommendationTest::testLaReponseNePorteNiAuteurNiCible |
| F23-S08 | Abus | 121 écartements · 429 | F | ReceivedRecommendationTest::testLe121eEcartementDeLHeureRecoitUn429 |
| F23-S09 | Intégrité | suppression du compte ou de l'envoi · lignes d'écartement supprimées | B | ReceivedRecommendationTest::testLaSuppressionDuCompteOuDeLEnvoiSupprimeLesEcartements |
| F23-S10 | Interface | accueil · rangée, mot, « Écarter » au clavier, 390 px | UI | HomePage.test.jsx « L’asso vous conseille (F23) » |

## Hors périmètre
- Liste « toutes mes recommandations reçues », réponse ou remerciement, notification.
