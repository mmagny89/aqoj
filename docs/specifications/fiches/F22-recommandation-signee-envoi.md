# F22 — Recommandation signée : envoi

Statut : livrée (mergée dans develop le 2026-12-15 ; contrôles complets verts) · Taille : M · Dépend de : F13, F15 (fiche du jeu), F11/F12 (adhésion)

## Récit
En tant qu'animateur, je veux conseiller un jeu à un membre ou à tous, avec mon mot, afin que l'asso fasse des recommandations personnelles.

## Règles de gestion
- Table `association_recommendation` (`id`, `game_id` FK `ON DELETE CASCADE`, `author_id` FK `ON DELETE CASCADE`, `recipient_id` FK `ON DELETE CASCADE` nul = tous, `author_name`, `note`, `created_at`, `expires_at` = création + 60 jours). `CHECK` sur la longueur de `note` (≤ 280). Index unique partiel sur (`game_id`, `recipient_id`) pour un destinataire donné et sur `game_id` seul pour « tous » : un envoi identique **met à jour** le mot et prolonge l'expiration. Migration à la main (`IF NOT EXISTS`).
- `POST /api/recommendations` `{gameId, recipient: {email} | "all", authorName, note?}`, réservé à `ROLE_ANIMATOR` (admin inclus), 60 envois par heure et par animateur.
- `authorName` : 2 à 30 caractères, mêmes règles que le nom affiché de F18 (sans e-mail ni URL, nettoyé, NUL → 422), pré-rempli avec le dernier nom utilisé. `note` : texte brut rogné, 280 au plus, facultative. `gameId` : jeu de base existant (404/422 sinon).
- **Pas d'énumération** : la réponse est **la même (204)** que l'e-mail corresponde ou non à un compte actif ; sans compte actif (inconnu, ou adhésion expirée en mode `adhesion`, même logique que `User::requiresMembership()`), **aucune ligne n'est créée**. L'interface dit : « Envoyée si l'adresse correspond à un membre actif. » L'e-mail est comparé sans casse et n'est **jamais stocké** ni journalisé.
- Un animateur ne peut pas se l'envoyer à lui-même (204 sans effet, comme ci-dessus).
- **Mes envois** : `GET /api/recommendations/sent` rend les envois non expirés de l'animateur (admin : les siens seulement) : jeu, `authorName`, `note`, date, cible `tous` ou `un membre`, **jamais l'identité du destinataire**. `DELETE /api/recommendations/{id}` retire un envoi : l'auteur ou un admin ; 404 pour un autre animateur.
- **Purge** : `app:recommendations:purge` supprime les lignes expirées, planifiée chaque nuit par le `worker` (`MainSchedule`, `docker compose restart worker` après déploiement), trace dans `job_run`.
- Interface : sur la fiche d'un jeu, un bloc « Conseiller ce jeu » pour les animateurs (e-mail ou « Tous les membres », signature, mot, compteur 280), et un écran « Mes envois ». Absent pour un membre simple.
- Rien dans les journaux : ni e-mail, ni mot, ni nom. `PrivacyPage.jsx` décrit la recommandation (60 jours, visible du seul destinataire), date `updated`.

## Critères d'acceptation
- [ ] Un animateur envoie à un e-mail valide : une ligne avec `recipient_id`, `expires_at` à +60 jours
- [ ] Même réponse 204 pour un e-mail inconnu : aucune ligne créée
- [ ] E-mail d'un compte expiré (mode `adhesion`) : 204, aucune ligne
- [ ] « Tous les membres » : `recipient_id` nul
- [ ] Membre simple : 403 ; anonyme : 401
- [ ] Rejeu du même envoi : une seule ligne, expiration prolongée
- [ ] 61ᵉ envoi de l'heure : 429
- [ ] Nom ou mot invalide (1 ou 31 caractères, e-mail, URL, NUL, mot de 281) : 422
- [ ] `sent` ne contient ni e-mail ni identifiant de destinataire ; un autre animateur ne peut pas supprimer l'envoi (404)
- [ ] La purge supprime les lignes expirées et laisse les autres ; suppression du compte du destinataire : cascade
- [ ] Aucun e-mail du destinataire ni mot dans les journaux d'un envoi
- [ ] 390 px et bureau, formulaire utilisable au clavier

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F22-S01 | Nominal | animateur · envoi à un membre actif · ligne créée | F | AssociationRecommendationTest::testLAnimateurEnvoieAUnMembreActif |
| F22-S02 | Droits | e-mail inconnu · envoi · 204, 0 ligne | F | testUnEmailInconnuDonneLaMemeReponseSansLigne, testSEnvoyerASoiMemeNeFaitRien |
| F22-S03 | États | compte expiré en mode `adhesion` · envoi · 204, 0 ligne | F | testUnCompteExpireEnModeAdhesionNeRecoitRien |
| F22-S04 | Nominal | « tous » · envoi · `recipient_id` nul | F | testTousLesMembresLaisseLeDestinataireNul, RecommendGame.test.jsx |
| F22-S05 | Droits | membre simple · POST · 403 ; anonyme · 401 | F | testMembreSimple403EtAnonyme401 |
| F22-S06 | Rejeu | même envoi deux fois · une ligne, expiration prolongée | F | testLeRejeuMetAJourLaLigneEtProlongeLExpiration |
| F22-S07 | Abus | 61 envois · 429 | F | testLe61eEnvoiDeLHeureRecoitUn429 |
| F22-S08 | Limites | nom de 1, 2, 30, 31 caractères ; mot de 280 et 281 ; NUL ; e-mail dans le nom | F | testLesLimitesDeLaSignatureEtDuMot |
| F22-S09 | Données | `sent` · aucune identité de destinataire | F | testSentNeContientAucuneIdentiteDeDestinataire, SentRecommendationsPage.test.jsx |
| F22-S10 | Droits | autre animateur · DELETE d'un envoi · 404 ; auteur et admin · 204 | F | testSeulLAuteurOuUnAdminSupprime |
| F22-S11 | Intégrité | doublon (jeu, destinataire) en SQL refusé ; suppression du compte, du jeu : cascade | B | testLIntegriteEnBase |
| F22-S12 | États | lignes expirées et valides · purge · seules les expirées partent | F | testLaPurgeNeSupprimeQueLesExpires |
| F22-S13 | Données | journaux d'un envoi · ni e-mail ni mot | F | testLesJournauxNeContiennentNiEmailNiMotNiNom |
| F22-S14 | Interface | 390 px, clavier, message « envoyée si… » | UI | RecommendGame.test.jsx (clavier, message) ; 390 px et bureau vus dans le navigateur le 2026-12-15 |

## Hors périmètre
- E-mail ou notification au destinataire, confirmation de l'existence du compte à l'animateur, envoi à une sélection déduite des goûts, modification groupée.
