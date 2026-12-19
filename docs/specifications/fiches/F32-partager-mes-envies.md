# F32 — Partager mes envies (réglage et API)

Statut : livrée · Taille : M · Dépend de : F00 · Cahier : `cahier-envies-a-emmener.md`

## Récit
En tant que membre, je veux choisir de montrer mes envies de jeu aux autres membres sous un nom de mon choix, afin qu'ils sachent quoi emmener ; et pouvoir arrêter à tout moment.

## Règles de gestion
- Table `wish_sharing` (`user_id` clé primaire, `display_name`, `created_at`), clé étrangère `ON DELETE CASCADE` ; la présence d'une ligne vaut consentement. Migration à la main.
- **Nom affiché** : règles de `cleanName` de F18 (2 à 30 caractères, sans e-mail ni URL, nettoyé, octet NUL → 422) ; pré-rempli avec le dernier nom utilisé en F18 s'il existe ; jamais déduit de l'e-mail ni de `bggUsername`.
- `PUT /api/user/wish-sharing` `{displayName}` active ou met à jour (idempotent) ; `DELETE` désactive (204) ; plafond 120 écritures par heure et par membre (limiteur dédié). Lecture : `GET /api/user/wish-sharing` → `{enabled, displayName}` (nom pré-rempli même désactivé).
- Désactiver ne supprime **aucune** envie (`game_feedback` intact), seulement la visibilité.
- Les envies existantes ne sont visibles qu'après activation ; avant, aucune ligne de `wish_sharing`, rien d'exposé.
- Le réglage est affiché en tête de « Mes envies de jeu » (voir « À trancher » du cahier), case décochée par défaut, avec une phrase disant qui voit quoi.
- `PrivacyPage.jsx` : partage décrit (consentement, retrait en un clic, nom visible des autres membres) ; date `updated`.

## Critères d'acceptation
- [ ] Un membre qui n'a rien activé n'est visible d'aucun autre
- [ ] Activer sans nom valide : 422 ; avec un nom valide : les envies deviennent lisibles (F33)
- [ ] Désactiver retire le membre d'« À emmener » des autres, sans supprimer ses envies
- [ ] Rejeu du PUT sans doublon, nom mis à jour ; 121ᵉ écriture de l'heure refusée (429)
- [ ] Suppression du compte : ligne `wish_sharing` supprimée
- [ ] Les réponses ne contiennent ni e-mail ni identifiant d'autrui
- [ ] 390 px et bureau, case accessible au clavier avec libellé

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F32-S01 | Nominal | membre · PUT nom valide · GET → `enabled: true`, nom | F | WishSharingTest::testActiverPuisLireRendLeNom |
| F32-S02 | États | partage actif · DELETE · GET → `enabled: false`, envies intactes | F | testDesactiverGardeLesEnvies |
| F32-S03 | Limites | nom vide, 1 ou 31 caractères, e-mail, URL, octet NUL · 422 | F | testLesNomsInvalidesSontRefuses |
| F32-S04 | Rejeu | double PUT · une ligne, nom mis à jour | F | testLeRejeuDuPutNeDoublePasEtMetLeNomAJour |
| F32-S05 | Intégrité | doublon `user_id` en SQL refusé ; suppression du compte en cascade | B | testLaCleRefuseLeDoublonEtLaSuppressionDuCompteCascade |
| F32-S06 | Abus | 121 écritures · 429 | F | testLe121eAppelDeLHeureRecoitUn429 |
| F32-S07 | Droits | anonyme · 401 | F | testUnAnonymeRecoitUn401 |
| F32-S08 | Données | réponses JSON sans e-mail ni id d'utilisateur ; rien de personnel dans les journaux | F | testLesReponsesNeContiennentNiEmailNiIdentifiant (journaux non testés) |
| F32-S09 | Interface | case décochée par défaut, libellé, clavier, 390 px et bureau | UI | WishSharing.test.jsx ; 390 px vérifié en iframe sur /a-emmener |

## Hors périmètre
- La page « À emmener » (F33) ; le partage par jeu.
