# F13 — Rôle animateur

Statut : validée · Taille : S · Dépend de : F00

## Récit
En tant qu'administratrice, je veux désigner des animateurs qui peuvent écrire le mot de l'asso sans accéder à toute l'administration, afin de déléguer sans ouvrir `/admin`.

## Règles de gestion
- Colonne `user.is_animator` (booléen, `NOT NULL DEFAULT false`), migration SQL à la main (`IF NOT EXISTS`).
- `ROLE_ANIMATOR` ajouté par `User::getRoles()` ; un admin ne l'est pas implicitement dans la base, mais passe les gardes « animateur » (hiérarchie `ROLE_ADMIN` ⊃ `ROLE_ANIMATOR`).
- `app:user:animator <e-mail> [--revoke]`, sur le modèle de `app:user:admin` ; e-mail inconnu = erreur sans effet.
- `ROLE_ANIMATOR` n'ouvre **pas** `^/api/admin`. Le drapeau est exposé au compte lui-même (`/api/auth/me`), jamais aux autres membres.
- Un compte sans adhésion valide (F11/F12) reste bloqué même animateur, sauf dispense existante.

## Critères d'acceptation
- [ ] `app:user:animator x@y` pose le drapeau ; `--revoke` le retire ; e-mail inconnu : code de sortie ≠ 0, rien modifié
- [ ] Un animateur obtient 403 sur `GET /api/admin/games`
- [ ] Un admin passe une garde `ROLE_ANIMATOR`
- [ ] `isAnimator` figure dans la réponse de `/api/auth/me` du compte, absent de toute réponse concernant un autre membre
- [ ] Migration rejouable et valeur par défaut `false` conservée sur les comptes existants

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F13-S01 | Nominal | membre · commande · drapeau posé, rôle présent | F | AnimatorRoleTest::testLaCommandePoseLeDrapeauEtLeRole |
| F13-S02 | États | animateur · `--revoke` · rôle retiré | F | AnimatorRoleTest::testRevokeRetireLeRole |
| F13-S03 | Erreurs | e-mail inconnu · commande · échec, rien modifié | F | AnimatorRoleTest::testEmailInconnuEchoueSansRienModifier |
| F13-S04 | Droits | animateur · `/api/admin/games` · 403 | F | AnimatorRoleTest::testUnAnimateurNOuvrePasLAdministration |
| F13-S05 | Droits | admin · garde animateur · accepté | F | AnimatorRoleTest::testUnAdminPasseLaGardeAnimateur |
| F13-S06 | Données | membre · lecture du profil d'un autre · pas de `isAnimator` | F | AnimatorRoleTest::testIsAnimatorSeulementPourLeCompteLuiMeme |
| F13-S07 | Intégrité | migration sur base peuplée · défaut `false` | B | AnimatorRoleTest::testLaColonneADefautFauxSurLesComptesExistants |

## Hors périmètre
- Interface d'attribution dans `/admin` (commande seulement).
- Recommandation signée par l'asso (TODO §4).
