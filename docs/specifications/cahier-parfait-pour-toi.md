# Cahier des charges — « Parfait pour toi »

Statut : validé (2026-12-15), fiches F19 à F24 validées · Source : `TODO.md` §4 · Autres chantiers : `cahier-des-charges.md` (taxonomie), `cahier-ludotheque-manuelle.md`, `cahier-comprendre-un-jeu.md` (rôle animateur F13).

## Problème
Le profil de goûts se déclare aujourd'hui en cochant des **familles** (8 genres, six au plus) : abstrait pour un consommateur de jeux, et inutile pour qui n'a ni compte BGG ni ludothèque MyLudo (démarrage à froid). Le soir de jeu, trouver « quoi sortir » demande de régler des filtres sur `/recommander`. Et l'asso ne peut pas dire à un membre « celui-là, il est pour toi ».

## Objectifs et critère de réussite
- Un membre sans historique obtient des recommandations pertinentes en **moins d'une minute**, en répondant à une question d'images (jeux connus), pas de vocabulaire.
- ~~Un membre sur téléphone obtient trois jeux en trois réponses (assistant « Ce soir », F21)~~ : supprimé le 2026-12-18, remplacé par « On joue à plusieurs ? » et les filtres de `/recommander`.
- Un animateur peut **offrir un jeu** à un membre ou à tous, avec son mot.
- Un membre peut chercher un jeu **pour un groupe** sans que les goûts d'un autre membre soient exposés.
- Critère : en recette (TODO §0, 5 à 10 membres), un membre sans historique dit, après le questionnaire, que « ça lui ressemble » .

## Utilisateurs et rôles
- **Membre** : répond au questionnaire, utilise le mode groupe, reçoit et écarte les recommandations de l'asso.
- **Animateur** (`is_animator`, F13) : choisit les jeux repères, envoie une recommandation signée. N'ouvre pas `/api/admin`.
- **Administrateur** : tout ce que fait l'animateur.

## Périmètre
Quatre lots, un lot livrable seul, dans cet ordre :
1. **Jeux repères** : liste de ~12 jeux connus (éditée par les animateurs, repli calculé), questionnaire « Lesquels as-tu aimés ? » en images, fusionné avec « Je l'ai » dans l'écran « Construire ma ludothèque » (TODO §9).
2. **Assistant « Ce soir »** : écran dédié mobile, trois questions (combien, combien de temps, ambiance), trois jeux.
3. **Recommandation signée par l'asso** : envoi par un animateur (destinataire = e-mail exact ou tous les membres), mot de l'animateur, réception sur l'accueil, possibilité de l'écarter.
4. **Recommandation de groupe** : on part de soi, on ajoute des invités anonymes décrits par des jeux repères aimés ; l'outil croise.

## Décisions de cadrage (2026-12-15)
- **« J'ai aimé » réutilise `game_feedback`** : cocher un jeu repère aimé pose le verdict existant `played_liked` (source `user`) ; il nourrit déjà le profil déduit et le « Pourquoi ce jeu ? ». Aucun second modèle de goûts. Les goûts déclarés (familles) restent, facultatifs.
- **Jeux repères** : liste éditée en admin par les animateurs (≈ 12, couvrant les 8 genres), **repli calculé** (les jeux les plus présents dans les ludothèques des membres, un par genre, seuil de 3 membres comme la grille « Lesquels as-tu ? ») tant que la liste est vide. Images servies par le CDN de BGG, jamais copiées.
- **« Ce soir »** : écran dédié `/ce-soir`, une question par écran, périmètre « ludothèque de l'asso et des membres » par défaut. **Aucune nouvelle logique de recommandation** : il appelle le moteur existant (`ContextFilters`, `recommendTonight`/`recommendDiscover`). `/recommander` reste le mode expert.
- **Recommandation signée** : destinataire désigné par **e-mail exact** (aucune liste, aucune recherche de membres) ou « tous les membres » ; la réponse d'envoi est **identique** que le compte existe ou non (pas d'énumération). L'e-mail n'est jamais stocké (seul `user_id`). Pas d'e-mail envoyé : la recommandation apparaît sur l'accueil du destinataire. Signature = prénom saisi par l'animateur (mêmes règles que le nom affiché de F18). Le destinataire peut l'écarter ; elle expire à 60 jours.
- **Groupe : invités anonymes seulement.** Aucun accès aux goûts d'un autre membre. Un invité est décrit à la volée par quelques jeux repères qu'il aime (même grille que le lot 1), **rien n'est enregistré**. Conséquence sur le TODO : « écarter les jeux déjà connus de tous » devient « écarter les jeux que **je** connais déjà et ceux que j'ai écartés » (les invités n'ont pas d'historique) ; « favoriser ceux qu'un présent possède » devient « favoriser la ludothèque de l'asso, puis la mienne ».

## Hors périmètre
- Notifications (e-mail, push) d'une recommandation signée.
- Recherche, liste ou sélection de membres par un animateur ; sélection « tous ceux qui aiment le genre X » (croisement déductif de goûts individuels).
- Groupe avec comptes de membres ; sauvegarde d'un groupe ou d'un invité.
- Générer des recommandations par un modèle de langage.
- Recalage des poids de similarité (F06, reporté).
- Idées cadeaux (TODO §5), sélections de l'asso (§6), scan du code-barres (§7).

## Contraintes
- **Aucun appel externe pendant une requête de lecture** ; aucun appel à BGG : tout est calculé en base.
- Cartes et images : CDN de BGG déjà autorisé par la CSP ; rien à élargir.
- Mode worker FrankenPHP : aucun état de requête dans une propriété de service.
- Migrations : SQL à la main (`IF NOT EXISTS`), jamais `schema:update`.
- Accessibilité : grille de jeux repères utilisable au clavier (cases à cocher avec libellé = nom du jeu), cibles ≥ 44 px, une question par écran avec focus déplacé au titre, vérification à 390 px et en bureau.
- Réseaux : limites de débit sur toute écriture (120 par heure et par membre, comme F18) ; envoi de recommandation : 60 par heure et par animateur.

## Données personnelles
- **Aimé = donnée de goût individuelle**, déjà couverte par `game_feedback` (supprimé en cascade avec le compte) ; rien de nouveau, mais `PrivacyPage.jsx` le dit explicitement pour le questionnaire.
- **Recommandation signée** : lien (animateur → destinataire, jeu, mot) conservé 60 jours puis purgé ; visible du seul destinataire (et de son auteur dans sa liste d'envois, sans l'identité du destinataire). Rien dans les journaux (ni e-mail, ni mot).
- **Groupe** : invités éphémères, jamais journalisés ni stockés.
- `PrivacyPage.jsx` et sa date `updated` mises à jour (CLAUDE.md racine).

## Données manipulées
`Game`, `game_feedback` (lecture/écriture existantes) · nouvelle table `reference_game` (`game_id`, `position`) · nouvelle table `association_recommendation` (`id`, `game_id`, `author_id`, `recipient_id` nul = tous, `author_name`, `note` ≤ 280, `created_at`, `expires_at`) et table des écartements (`recommendation_id`, `user_id`) · aucune table pour « Ce soir » ni pour le groupe.

## À trancher
- **Nombre de jeux repères** et **minimum de jeux aimés** pour valider le questionnaire : proposition 12 et 3 (le questionnaire reste passable sans minimum).
- **Correspondance ambiance → familles** pour « Ce soir » : proposition *Calme et réflexion* = Stratégie, Enquête ; *Rires et ambiance* = Ambiance, Rapide, Familial ; *Tous ensemble* = Coopératif ; *Peu importe* = aucun filtre.
- **Taille maximale du groupe** et nombre de jeux repères par invité : proposition 8 invités, 6 jeux chacun.
- **Texte de la page de confidentialité** (relu par Mylène).
