# F18 — Qui peut m'expliquer ?

Statut : validée · Taille : M · Dépend de : F00 (ludothèque F07–F09 livrée)

## Récit
En tant que membre, je veux voir qui est volontaire pour m'expliquer un jeu, afin de le découvrir avec quelqu'un plutôt qu'avec la règle ; en tant que possesseur, je veux choisir d'être affiché ou non.

## Règles de gestion
- Table `explainer` (`user_id`, `game_id`, `display_name`, `created_at`), clé unique (`user_id`, `game_id`), clés étrangères `ON DELETE CASCADE`. Migration à la main.
- **Nom affiché** (décision du 2026-12-15 : le compte n'a pas de pseudo) : saisi par le membre en cochant, 2 à 30 caractères, sans e-mail ni URL, nettoyé (espaces, caractères de contrôle, octet NUL → 422) ; pré-rempli avec le dernier nom utilisé ; modifiable par un nouveau `PUT` (idempotent). Jamais déduit de l'e-mail ni de `bggUsername`. Pas d'unicité imposée.
- Opt-in par jeu : case « Je veux bien expliquer ce jeu », **décochée par défaut**, proposée seulement si le jeu est dans sa ludothèque (`user_game`). `PUT`/`DELETE /api/games/{id}/explain`, plafond de 120 écritures par heure et par membre.
- Retirer le jeu de sa ludothèque (« Je ne l'ai plus », nettoyage de ludothèque, suppression du compte) supprime le volontariat.
- Lecture : `GET /api/games/{id}` renvoie `explainers` : noms affichés des volontaires **actifs** (hors mode `adhesion`, tous les comptes ; en mode `adhesion`, même logique que `User::requiresMembership()`, F11/F12), sans e-mail, sans identifiant interne, sans nombre de possesseurs ; le membre ne se voit pas lui-même dans la liste mais voit l'état de sa propre case. Aucune liste globale ni recherche par membre.
- Tri alphabétique ; 20 noms au plus puis « et N autres ».
- Aucun contact intégré : seulement la liste. Rien de personnel dans les journaux.
- `PrivacyPage.jsx` : volontariat décrit (base : consentement, retrait en un clic) ; date `updated`.

## Critères d'acceptation
- [ ] Posséder un jeu n'affiche jamais le membre : seul le volontariat l'affiche
- [ ] Case absente pour un jeu non possédé ; cochée puis décochée : le nom disparaît
- [ ] « Je ne l'ai plus » retire le volontariat dans la même opération
- [ ] Un compte expiré ou supprimé n'apparaît plus
- [ ] La réponse ne contient ni e-mail ni id d'utilisateur ; énumération impossible (pas d'endpoint par membre)
- [ ] Rejeu du PUT sans doublon ; 121ᵉ écriture de l'heure refusée
- [ ] Suppression du compte : lignes `explainer` supprimées
- [ ] 390 px et bureau, case accessible au clavier avec libellé

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F18-S01 | Nominal | possesseur · coche · autre membre voit le nom saisi | F | ExplainerTest::testLePossesseurCocheEtUnAutreMembreVoitLeNomSaisi ; Explainers.test.jsx |
| F18-S02 | Droits | possesseur non volontaire · fiche d'un autre · absent | F | ExplainerTest::testPosséderUnJeuNAfficheJamaisLeMembre |
| F18-S03 | Droits | jeu non possédé · PUT · 403/422 | F | ExplainerTest::testUnJeuNonPossedeEstRefuse |
| F18-S04 | États | volontaire · « Je ne l'ai plus » · volontariat supprimé | F | ExplainerTest::testDecocherEtNeLAvoirPlusRetirentLeVolontariat, testLeNettoyageDeLudotheque… ; GameDetailPage.test.jsx |
| F18-S05 | États | volontaire dont l'adhésion a expiré · fiche · absent | F | ExplainerTest::testUnCompteExpireNApparaitPlus |
| F18-S06 | Rejeu | double PUT · une ligne | F | ExplainerTest::testLeRejeuDuPutNeDoublePasEtMetLeNomAJour |
| F18-S07 | Intégrité | doublon (user, game) en SQL · refusé ; suppression du compte · cascade | B | ExplainerTest::testLaCleUniqueRefuseLeDoublonEtLaSuppressionDuCompteCascade |
| F18-S08 | Données | réponse JSON · aucun e-mail ni id | F | ExplainerTest::testLaReponseNeContientNiEmailNiIdentifiantDeMembre |
| F18-S09 | Abus | 121 écritures · refus | F | ExplainerTest::testLe121eAppelDeLHeureRecoitUn429 |
| F18-S10 | Limites | 0 volontaire · bloc absent ; 25 · 20 + « et 5 autres » | F/UI | ExplainerTest::testLaListeEstPlafonneeA20NomsTries ; Explainers.test.jsx |
| F18-S12 | Limites | nom vide, 1 ou 31 caractères, e-mail ou URL, octet NUL · 422 | F | ExplainerTest::testLesNomsInvalidesSontRefuses |
| F18-S11 | Interface | 390 px et bureau, clavier | UI | Explainers.test.jsx (clavier, libellé) ; 390 px non vérifié |

## Hors périmètre
- Messagerie, rendez-vous, notification au volontaire, liste « mes jeux à expliquer » globale.
