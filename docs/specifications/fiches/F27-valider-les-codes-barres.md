# F27 — Valider les codes-barres en administration

Statut : réalisée (2026-12-16, sur feat/codes-barres-moderation) · Taille : M · Dépend de : F25

## Récit
En tant qu'administrateur, je veux valider, refuser ou corriger les liens proposés afin que les scans ouvrent la bonne fiche.

## Règles de gestion
- Onglet « Codes-barres » de l'administration (`ROLE_ADMIN`), avec le nombre de propositions en attente.
- **File** : une ligne par couple code + jeu, la plus ancienne d'abord, paginée : code, jeu proposé, auteur (ou « import »), date, et le jeu actuellement lié au code s'il y en a un.
- **Valider** : le lien est créé avec la source `admin` ; toutes les propositions de ce code sont supprimées. Si le code est déjà lié à un autre jeu, le remplacement demande une confirmation.
- **Refuser** : la proposition est supprimée, le lien éventuel ne change pas. Un refus n'empêche pas une nouvelle proposition.
- **Corriger / retirer** : recherche par code ou par jeu parmi les liens validés ; changer le jeu ou supprimer le lien.
- L'auteur disparaît avec la proposition : rien n'est conservé après traitement.
- Routes sous `/api/admin/barcodes`.

## Critères d'acceptation
- [x] Valider rend le code reconnu au scan suivant
- [x] Refuser retire la ligne sans toucher au lien existant
- [x] Remplacer un lien existant demande une confirmation
- [x] Un lien validé peut être corrigé ou retiré
- [x] Un non-administrateur reçoit 403 sur toutes les routes
- [x] Après traitement, aucun identifiant d'auteur ne reste en base
- [x] Utilisable à 390 px et au clavier ; aide d'administration à jour

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F27-S01 | Nominal | proposition · validation · lien `admin`, file vidée de ce code | F | `AdminBarcodesTest` (valider) |
| F27-S02 | Nominal | proposition · refus · supprimée | F | `AdminBarcodesTest` (refuser) |
| F27-S03 | Limites | file vide · message ; deux jeux proposés pour un code · valider l'un retire l'autre | F, UI | `AdminBarcodesTest`, `AdminBarcodesPage.test.jsx` |
| F27-S04 | Erreurs | proposition déjà traitée · 404, la liste se recharge | F, UI | `AdminBarcodesTest`, `AdminBarcodesPage.test.jsx`, `f27-codes-barres.spec.ts` |
| F27-S05 | Droits | membre · 403 ; anonyme · 401 | F | `AdminBarcodesTest`, `AdminRoutesGuardTest` |
| F27-S06 | États | code déjà lié · validation sans confirmation · 409, lien inchangé | F | `AdminBarcodesTest` (confirmation) |
| F27-S07 | Rejeu | double validation · un seul lien, pas d'erreur 500 | F | `AdminBarcodesTest` (déjà traitée) |
| F27-S08 | Données | après validation ou refus · aucune ligne ne porte l'auteur | F | `AdminBarcodesTest` (valider, refuser) |
| F27-S09 | Interface | 390 px, clavier, confirmation annoncée, focus rendu à la liste | UI | `f27-codes-barres.spec.ts`, `AdminBarcodesPage.test.jsx` |

## Hors périmètre
- Notification au membre, historique de modération, traitement en lot.
- Création manuelle d'un lien sans proposition ni scan.
