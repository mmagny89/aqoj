# F10 — edj : vérification d'adhésion serveur à serveur

Statut : livrée (mergée dans develop le 2026-12-15 ; contrôles complets verts) · Taille : M · Dépend de : — · **Dépôt : `edj`** (public ; la fiche vit ici, le code dans `../edj`)

## Récit
En tant qu'association, je veux qu'aqoj puisse demander si un numéro d'adhérent est à jour, sans que le site expose autre chose, afin de réserver l'inscription aux adhérents sans leur créer de second compte.

## Règles de gestion
- Deux appels signés, `POST /api/aqoj/adhesion/verifier` et `POST /api/aqoj/adhesion/statut`, hors du pare-feu de session (pas de cookie, pas de CSRF).
  - `verifier` : corps `{numero, email}` ; réponse `{actif: true, jusqu_au: "AAAA-MM-JJ"}` ou `{actif: false}`.
  - `statut` : corps `{numero}` ; même réponse. Sert à la revérification d'un compte déjà rattaché (F12) : aqoj ne garde pas l'e-mail.
- **Une seule réponse négative** pour numéro inconnu, e-mail différent, adhésion expirée ou fiche anonymisée : rien ne distingue les cas.
- E-mail comparé après `trim` et mise en minuscules, à celui de **la fiche du membre** ; l'e-mail d'un tuteur ne compte pas. Un membre sans e-mail ne peut pas passer par `verifier`.
- « À jour » = la règle d'adhésion déjà en service dans edj (`MembershipStatus`), pas une seconde définition. `jusqu_au` = fin de la saison couverte.
- Signature : en-têtes `X-Aqoj-Horodatage` (secondes) et `X-Aqoj-Signature` = HMAC-SHA256 de `horodatage + "\n" + corps` ; horodatage accepté à ± 5 min ; comparaison à temps constant ; secret `AQOJ_PARTAGE_SECRET` en variable d'environnement, jamais committé (dépôt public), absent = fonction désactivée (404).
- Débit limité (par IP et global) ; échecs de signature journalisés sans corps ni numéro.
- Rien d'autre dans la réponse : ni nom, ni adresse, ni type d'adhésion. Aucun numéro ni e-mail dans les journaux.
- `SECURITE-DONNEES.md` et la page de confidentialité d'edj décrivent l'échange (finalité, données, destinataire, durée) ; `README`/`.env.dist` listent la variable sans valeur.

## Critères d'acceptation
- [ ] Appel signé, numéro + e-mail d'un adhérent à jour : `actif: true` et la date de fin
- [ ] Numéro inconnu, e-mail faux, adhésion expirée, fiche anonymisée : réponses strictement identiques
- [ ] Signature absente, fausse, ou horodatage hors tolérance : 401, sans détail
- [ ] Secret non défini : 404
- [ ] Le 31ᵉ appel d'une même minute (seuil à fixer) reçoit 429
- [ ] Aucun numéro, e-mail ni secret dans les journaux ni dans le dépôt

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F10-S01 | Nominal | adhérent à jour · `verifier` signé · actif + date | F | AqojAdhesionTest::testVerifyReturnsActiveAndSeasonEndForAMemberUpToDate (edj) |
| F10-S02 | Nominal | adhérent à jour · `statut` signé · actif + date | F | AqojAdhesionTest::testStatusReturnsActiveAndSeasonEndFromTheNumberAlone (edj) |
| F10-S03 | Abus | numéro inconnu, e-mail faux, expiré, anonymisé · corps de réponse identiques | F | AqojAdhesionTest::testEveryNegativeCaseGivesTheSameResponse (edj) |
| F10-S04 | Droits | pas de signature / mauvaise / rejouée après 5 min · 401 | F | AqojAdhesionTest::testMissingWrongOrStaleSignatureIsRefusedWithoutDetail (edj) |
| F10-S05 | Erreurs | secret absent · 404 ; JSON invalide · 400 | F | AqojAdhesionTest::testWithoutSecretTheEndpointsDoNotExist, testInvalidJsonOrMissingFieldsGiveBadRequest (edj) |
| F10-S06 | Abus | rafale d'appels · 429 | F | AqojAdhesionTest::testThirtyFirstCallInAMinuteIsRateLimited (edj) |
| F10-S07 | Limites | e-mail en majuscules ou avec espaces · accepté ; membre sans e-mail · inactif | U | AdhesionVerifierTest::testEmailIsComparedAfterTrimAndLowercase (edj) |
| F10-S08 | Données | réponse · seulement `actif` et `jusqu_au` ; journaux sans numéro | F | AqojAdhesionTest::testResponseHoldsOnlyTheTwoKeysAndLogsCarryNoNumberNorEmail (edj) |

## Hors périmètre
- SSO, compte edj, écriture dans edj depuis aqoj.
