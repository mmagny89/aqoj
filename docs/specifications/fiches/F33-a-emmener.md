# F33 — « À emmener » : les envies des autres sur mes jeux

Statut : validée · Taille : M · Dépend de : F32

## Récit
En tant que membre, je veux voir, parmi les jeux de ma ludothèque, ceux que d'autres membres aimeraient jouer, afin de savoir lesquels emmener.

## Règles de gestion
- `GET /api/user/to-bring` : jeux présents à la fois dans **ma** ludothèque (`user_game`) et dans les envies (`game_feedback.verdict = 'want_to_play'`) d'**autres** membres ayant une ligne `wish_sharing` et un compte actif (hors mode `adhesion`, tous ; en mode `adhesion`, même logique que `ExplainerRepository::activeCondition`).
- Pour chaque jeu : la carte de jeu habituelle + `wishers` : noms affichés triés, 20 au plus puis `others` (nombre). L'appelant n'y figure jamais (ses propres envies restent dans « Mes envies de jeu »).
- Tri : nombre de membres décroissant, puis titre ; 60 jeux au plus.
- Aucun e-mail, aucun identifiant interne, aucun endpoint par membre ni par jeu hors ludothèque de l'appelant : on ne voit pas les envies sur un jeu qu'on ne possède pas.
- Un jeu dont l'envie a été retirée (partie enregistrée, annulation) ou dont le membre a coupé le partage disparaît ; retirer le jeu de ma ludothèque le retire de ma page.
- Page `/a-emmener` (route front, pas de nouveau préfixe Caddy), entrée de menu sous « Ma ludothèque ». État vide : texte expliquant que personne ne partage encore, avec lien vers le réglage de F32. Si l'appelant ne partage pas lui-même, une phrase l'invite à le faire (sans l'exiger).
- Aucun appel externe ; lecture seule.

## Critères d'acceptation
- [ ] A partage et souhaite X ; B possède X : B voit X avec « A »
- [ ] B ne possède pas X : X absent de la page et de l'API
- [ ] A ne partage pas (jamais activé ou désactivé) : A n'apparaît pas
- [ ] Compte expiré (mode `adhesion`) ou supprimé : n'apparaît plus
- [ ] Mes propres envies n'apparaissent pas dans ma liste
- [ ] Réponse sans e-mail ni id d'utilisateur ; 20 noms au plus puis « et N autres »
- [ ] État vide compréhensible ; 390 px et bureau, navigation clavier

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F33-S01 | Nominal | A partage, souhaite X ; B possède X · GET · X avec « A » | F | ToBringTest::testLeJeuDeMaLudotheque… |
| F33-S02 | Droits | B ne possède pas X · GET · absent | F | ToBringTest::testUnJeuNonPossedeEstAbsent |
| F33-S03 | Droits | A n'a pas activé le partage · GET · absent | F | ToBringTest::testUnMembreQuiNePartagePasNApparaitPas |
| F33-S04 | États | A désactive, ou retire l'envie, ou enregistre une partie · GET · disparu | F | ToBringTest::testLeJeuDisparait… |
| F33-S05 | États | A expiré en mode `adhesion` · GET · absent | F | ToBringTest::testUnCompteExpire… |
| F33-S06 | Droits | ma propre envie sur mon jeu · GET · absente | F | ToBringTest::testMesPropresEnviesNApparaissentPas |
| F33-S07 | Limites | 0 souhaiteur · page vide ; 25 · 20 noms + « et 5 autres » | F/UI | ToBringTest::testVingtNomsAuPlus… ; ToBringPage.test.jsx |
| F33-S08 | Droits | anonyme · 401 | F | ToBringTest::testUnAnonymeRecoitUn401 |
| F33-S09 | Données | réponse sans e-mail ni id d'utilisateur | F | ToBringTest::testLaReponseNeContientNiEmail… |
| F33-S10 | Interface | 390 px et bureau, clavier, état vide | UI | ToBringPage.test.jsx (état vide, invitation) ; 390 px et clavier : à vérifier à la main |

## Hors périmètre
- Réserver un jeu (« j'emmène »), notifier le souhaiteur, contacter un membre.
- Envies sur les jeux de la ludothèque de l'asso ; ligne sur la fiche d'un jeu.
