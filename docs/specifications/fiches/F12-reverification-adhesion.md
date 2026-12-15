# F12 — aqoj : revérification des adhésions

Statut : livrée (mergée dans develop le 2026-12-15 ; contrôles complets verts) · Taille : S · Dépend de : F11

## Récit
En tant qu'association, je veux qu'un membre dont l'adhésion n'est pas renouvelée perde l'accès à aqoj sans perdre son compte, afin que la plateforme reste réservée aux adhérents.

## Règles de gestion
- Tâche planifiée du `worker` (`MainSchedule`), chaque nuit : pour chaque compte rattaché dont `membership_valid_until` est passée ou dans les 7 jours, appel `statut` (F10) avec le numéro seul. Actif : la date de fin est mise à jour. Inactif : compte marqué « adhésion expirée ».
- Compte expiré : mêmes restrictions que « sans adhésion » (F11, 403 `adhesion_requise`), message « Votre adhésion n'est plus à jour », lien vers le formulaire de rattachement (numéro + e-mail) pour réactiver après renouvellement. Données, ludothèque et goûts conservés intacts.
- Aucune modification d'un compte dispensé (vip, admin, code dispensé).
- edj injoignable : aucun compte n'est modifié ; après 3 nuits d'échec, alerte à `ALERT_EMAIL`. Une date de fin dépassée reste tolérée 7 jours (le temps du renouvellement côté association) avant blocage.
- Passage enregistré dans `job_run` (purge à 90 jours, existante) avec les comptes vérifiés / expirés / en erreur, sans numéro ni e-mail.
- Prise en compte du verrou `BggJobLock` : sans objet (aucun appel BGG). Après ajout à `MainSchedule` : `docker compose restart worker`.
- `PrivacyPage.jsx` et `README.md` (tâches planifiées) mis à jour avec la date.

## Critères d'acceptation
- [ ] Un compte dont l'adhésion est renouvelée voit sa date de fin repoussée sans action
- [ ] Un compte non renouvelé, 7 jours après sa date de fin, est bloqué et rien n'est supprimé
- [ ] Un compte bloqué retrouve l'accès après rattachement d'une adhésion à jour
- [ ] edj coupé : aucun compte modifié, alerte à la 3ᵉ nuit
- [ ] Les comptes dispensés ne sont jamais touchés
- [ ] `job_run` ne contient ni numéro ni e-mail

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F12-S01 | Nominal | adhésion renouvelée côté edj · passage · date repoussée | F | MembershipReverifyTest::testF12S01 |
| F12-S02 | États | non renouvelée, délai de 7 jours dépassé · passage · compte expiré | F | MembershipReverifyTest::testF12S02 |
| F12-S03 | Limites | non renouvelée mais dans le délai · passage · toujours actif | F | MembershipReverifyTest::testF12S03 |
| F12-S04 | Erreurs | edj indisponible · rien modifié ; 3ᵉ nuit · alerte | F | MembershipReverifyTest::testF12S04 |
| F12-S05 | Droits | vip, admin, code dispensé · jamais touchés | F | MembershipReverifyTest::testF12S05 |
| F12-S06 | États | compte expiré · rattachement avec adhésion à jour · accès rendu | F | MembershipReverifyTest::testF12S06 |
| F12-S07 | Données | `job_run` · compteurs seulement | F | MembershipReverifyTest::testF12S07 |

## Hors périmètre
- Relances par e-mail avant expiration.
