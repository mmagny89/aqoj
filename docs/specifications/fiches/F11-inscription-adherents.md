# F11 — aqoj : inscription réservée aux adhérents

Statut : livrée (mergée dans develop le 2026-12-15 ; contrôles complets verts) · Taille : M · Dépend de : F10

## Récit
En tant qu'adhérent de l'association, je veux m'inscrire avec mon numéro d'adhérent et l'e-mail de mon adhésion, afin d'accéder à aqoj sans code d'invitation.

## Règles de gestion
- Formulaire d'inscription : e-mail du compte, mot de passe, **numéro d'adhérent**, **e-mail d'adhésion** (prérempli avec l'e-mail du compte, modifiable). Le **code d'invitation reste** une seconde voie (lien « J'ai un code d'invitation ») pour les non-adhérents.
- À l'envoi, aqoj appelle `verifier` (F10). Positif : compte créé (rôle `member`), `membership_number` et `membership_valid_until` enregistrés, e-mail de vérification envoyé comme aujourd'hui. Négatif : un seul message, « Numéro, e-mail ou adhésion non valides. Voir avec l'association. », sans dire lequel.
- **Un numéro = un compte** (index unique). Un numéro déjà rattaché reçoit le même message négatif.
- **On ne stocke que** le numéro et la date de fin. L'e-mail d'adhésion n'est jamais conservé ni journalisé.
- Débit : limiteur existant par IP, plus un limiteur d'**échecs** par IP et par numéro (une paire numéro + e-mail ne se devine pas par essais successifs).
- edj injoignable ou erreur : « Vérification momentanément impossible, réessayez plus tard », aucun compte créé, aucun usage de code consommé.
- **Comptes existants** : obligation immédiate. Un compte `member` sans numéro rattaché reçoit 403 `adhesion_requise` sur toute l'API sauf `/api/auth/*`, `/api/me` et `POST /api/account/membership` ; le front l'envoie sur `/compte/adhesion` (numéro + e-mail d'adhésion, même appel `verifier`). Rien n'est supprimé.
- **Dispenses** : rôles `vip` et admin ; un code d'invitation porte une case « dispense d'adhésion » (défaut : non), cochée par l'admin. Le compte créé par un tel code est dispensé.
- `REGISTRATION_REQUIRES_CODE` est remplacée par `REGISTRATION_MODE` : `adhesion` (défaut), `code`, `libre` (dev/tests). `GET /api/auth/registration` renvoie le mode.
- Secret `AQOJ_PARTAGE_SECRET` et URL d'edj en variables d'environnement (`.env.dist`, compose, workflow), jamais committés.
- Aucun appel à edj pendant une requête de lecture : seul l'appel d'inscription/rattachement est synchrone (invariant « pas d'appel externe » : exception bornée à documenter dans `CLAUDE.md`).
- `PrivacyPage.jsx` (échange avec edj, données stockées, durée) et sa date `updated`, `README.md` et l'aide mis à jour.

## Critères d'acceptation
- [ ] Inscription avec un couple valide : compte créé, numéro et date de fin enregistrés, e-mail d'adhésion absent de la base et des journaux
- [ ] Couple invalide, numéro déjà pris, adhésion expirée : même message, aucun compte
- [ ] Le code d'invitation fonctionne toujours et reste sans adhésion si la case dispense est cochée
- [ ] Un compte `member` existant sans numéro est bloqué (403) hors des routes de rattachement, puis débloqué après rattachement
- [ ] Les comptes `vip` et admin ne sont pas bloqués
- [ ] 6 échecs sur un même numéro en 10 min (seuil à fixer) : 429
- [ ] edj coupé : message d'indisponibilité, aucun compte créé
- [ ] Formulaire et page de rattachement utilisables à 390 px, au clavier, avec erreurs liées aux champs

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F11-S01 | Nominal | edj répond actif · inscription · compte créé avec numéro et date | F | MembershipTest::testF11S01 |
| F11-S02 | Abus | edj répond inactif · message unique, pas de compte | F | MembershipTest::testF11S02 |
| F11-S03 | Intégrité | numéro déjà rattaché · refus, index unique tient en concurrence | B | MembershipTest::testF11S03 |
| F11-S04 | Erreurs | edj en erreur ou délai dépassé · message d'indisponibilité, rien de créé ni consommé | F | MembershipTest::testF11S04 |
| F11-S05 | Nominal | code d'invitation · inscription sans adhésion si dispense, sinon refus | F | MembershipTest::testF11S05 |
| F11-S06 | Droits | `member` sans numéro · 403 hors routes de rattachement ; `vip`, admin · accès | F | MembershipTest::testF11S06 |
| F11-S07 | États | rattachement d'un compte existant · accès rendu, numéro unique | F | MembershipTest::testF11S07 |
| F11-S08 | Abus | échecs répétés sur un numéro · 429 | F | MembershipTest::testF11S08 |
| F11-S09 | Données | base et journaux après inscription · pas d'e-mail d'adhésion | F | MembershipTest::testF11S09 |
| F11-S10 | Interface | formulaire et rattachement · 390 px et bureau, clavier | UI | LoginPage.test.jsx, MembershipPage.test.jsx (390 px vérifié en iframe, bureau en navigateur) |

## Hors périmètre
- Revérification et perte d'accès à l'expiration (F12), création de compte par un animateur pour un membre sans e-mail (à fiche séparée si besoin).
