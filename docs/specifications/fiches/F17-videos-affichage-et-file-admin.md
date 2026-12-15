# F17 — Vidéos de règles : affichage et file admin

Statut : validée · Taille : M · Dépend de : F16, F14

## Récit
En tant que membre, je veux lancer la vidéo de règle depuis la fiche, afin de comprendre le jeu en quelques minutes ; en tant qu'admin, je veux départager les rapprochements douteux.

## Règles de gestion
- Fiche : si `rule_video` rattachée et disponible, bouton « Voir la règle en vidéo (X min) » **sans image ni requête vers YouTube** ; au clic seulement, l'iframe `https://www.youtube-nocookie.com/embed/<id>` est insérée avec son `title` (miniature `i.ytimg.com` chargée seulement après clic, décision du 2026-12-15). Champ `ruleVideo` (`{youtubeId, title}`) dans `GET /api/games/{id}`.
- CSP (`docker/php/Caddyfile` et, si la route y passe, `frontend/vite.config.js`) : `frame-src https://www.youtube-nocookie.com` et `img-src … https://i.ytimg.com` ; **aucun autre élargissement** ; vérifié dans la réponse réelle.
- File admin `/admin` (ROLE_ADMIN) : liste des vidéos `pending` avec candidats ; actions « rattacher à ce jeu » (`manual`), « ignorer » (`detached`), « détacher » une vidéo `auto` (`detached`). Une action est idempotente.
- Rattacher à un jeu qui a déjà une vidéo : remplace après confirmation, l'ancienne passe `detached`.
- `PrivacyPage.jsx` : YouTube, IP reçue au clic, lecture sans cookie ; date `updated` mise à jour.

## Critères d'acceptation
- [ ] Avant clic : aucune requête vers YouTube ni `ytimg` (réseau du navigateur vérifié)
- [ ] Après clic : la vidéo se lit ; l'iframe a un titre ; bouton ≥ 44 px, nom accessible, utilisable au clavier
- [ ] Jeu sans vidéo : aucun bouton
- [ ] La CSP autorise exactement les deux hôtes ajoutés
- [ ] Un admin rattache, ignore, détache ; un membre reçoit 403 sur la file
- [ ] Remplacer une vidéo demande confirmation ; l'ancienne devient `detached`
- [ ] 390 px et bureau vérifiés, sans débordement ; page de confidentialité à jour

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F17-S01 | Nominal | jeu avec vidéo · fiche · bouton présent | UI | `RuleVideo.test.jsx`, `GameDetailPage.test.jsx`, `VideosDisplayTest::testLaFicheExposeLaVideo` |
| F17-S02 | Données | fiche chargée sans clic · réseau · aucun appel YouTube | UI | `RuleVideo.test.jsx` (aucune iframe/img/fetch) ; réseau navigateur non vérifié |
| F17-S03 | Nominal | clic · iframe nocookie insérée avec titre | UI | `RuleVideo.test.jsx` |
| F17-S04 | Limites | jeu sans vidéo, vidéo indisponible · aucun bouton | F/UI | `VideosDisplayTest::testSansVideoOuIndisponibleRuleVideoEstNull`, `RuleVideo.test.jsx`, `GameDetailPage.test.jsx` |
| F17-S05 | Droits | membre · file admin · 403 | F | `VideosDisplayTest::testUnMembreNAPasAccesALaFile`, `AdminRoutesGuardTest` |
| F17-S06 | Nominal | admin · rattache un `pending` · `manual`, visible sur la fiche | F | `VideosDisplayTest::testAdminRattacheUnePending`, `AdminVideosPage.test.jsx` |
| F17-S07 | États | admin · détache une `auto` · `detached`, plus de bouton, survit à la passe | F | `VideosDisplayTest::testDetacherUneAutoSurvitALaPasse`, `testIgnorerUnePending` |
| F17-S08 | Rejeu | double clic « rattacher » · un seul effet | F | `VideosDisplayTest::testRattacherDeuxFoisNAQuUnEffet` |
| F17-S09 | Intégrité | remplacement · ancienne `detached`, une seule vidéo par jeu | F/B | `VideosDisplayTest::testRemplacerDemandeConfirmation`, `AdminVideosPage.test.jsx` |
| F17-S10 | Interface | 390 px et bureau, clavier | UI | `RuleVideo.test.jsx` (clavier) ; 390 px non vérifié |
| F17-S11 | Données | en-tête CSP · les deux hôtes seulement | F | `VideosDisplayTest::testLaCspAjouteExactementDeuxHotes` |

## Hors périmètre
- Liste de vidéos par jeu, lecture dans la liste de recherche, statistiques de lecture.
