# F19 — Jeux repères

Statut : validée · Taille : M · Dépend de : F00, F13 (rôle animateur)

## Récit
En tant qu'animateur, je veux choisir la douzaine de jeux connus qui servent de questionnaire de goûts, afin que les nouveaux membres répondent à des images plutôt qu'à des noms de mécaniques ; en tant que membre, je veux voir cette liste.

## Règles de gestion
- Table `reference_game` (`game_id` clé primaire et clé étrangère `ON DELETE CASCADE`, `position` entier unique ≥ 1). Migration SQL à la main (`IF NOT EXISTS`).
- **Édition** : `PUT /api/reference-games` `{gameIds: [int…]}` remplace toute la liste, réservé à `ROLE_ANIMATOR` (admin inclus), 120 écritures par heure et par animateur. 0 à 24 jeux ; seulement des jeux de base (422 sur une extension, un identifiant inconnu ou un doublon) ; l'ordre reçu fixe `position`. Liste vide = retour au repli.
- **Lecture** : `GET /api/reference-games` (tout membre) rend au plus 24 `{id, name, image, families, owned, liked}` : `owned` = dans la ludothèque du membre, `liked` = son verdict `played_liked`. Aucun compte de membres, aucun nom de possesseur.
- **Repli calculé** quand la liste est vide : pour chacune des 8 familles grand public, le jeu de base le plus présent dans `user_game` (au moins 3 membres, comme la grille « Lesquels as-tu ? »), un jeu par famille au plus, sans doublon, ≤ 12, classés par famille puis par présence. Moins de 3 résultats : liste vide (le questionnaire n'est alors pas proposé). Calcul en base seulement, aucun appel à BGG.
- Un jeu qui devient extension ou disparaît du catalogue sort de la liste sans erreur.
- Image : URL du CDN de BGG, jamais copiée. Sans image, la vignette porte le nom.
- Édition dans l'interface : écran « Jeux repères » réservé aux animateurs (recherche d'un jeu, ajout, retrait, ordre par boutons haut/bas, pas de glisser-déposer obligatoire).

## Critères d'acceptation
- [ ] Un animateur enregistre une liste de 12 jeux ; un membre la lit dans le même ordre
- [ ] Un membre simple reçoit 403 sur `PUT /api/reference-games`
- [ ] Liste vide et ≥ 3 membres possédant des jeux : le repli rend au plus un jeu par famille, jamais une extension
- [ ] Moins de 3 candidats : la lecture rend une liste vide
- [ ] La réponse ne contient aucun nombre de possesseurs ni identifiant de membre
- [ ] `owned` et `liked` reflètent le seul membre connecté
- [ ] Rejeu du PUT identique : même état, sans erreur ; 121ᵉ écriture de l'heure refusée
- [ ] Liste de 25 jeux, doublon, extension, identifiant inconnu : 422, liste inchangée
- [ ] Suppression d'un jeu du catalogue : la ligne disparaît (cascade)
- [ ] 390 px et bureau, écran d'édition utilisable au clavier

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F19-S01 | Nominal | animateur · PUT 12 jeux · un membre lit les 12, dans l'ordre | F | `ReferenceGamesTest::testAnimateurEnregistreDouzeJeuxEtMembreLitDansLOrdre` |
| F19-S02 | Droits | membre · PUT · 403 | F | `ReferenceGamesTest::testMembreSimpleRecoit403` |
| F19-S03 | Nominal | liste vide, jeux possédés par ≥ 3 membres · GET · un jeu par famille au plus | F | `ReferenceGamesTest::testLeRepliRendUnJeuParFamilleSansExtension` |
| F19-S04 | Limites | moins de 3 membres possesseurs · GET · liste vide | F | `ReferenceGamesTest::testSousLeSeuilLaListeEstVide` |
| F19-S05 | Limites | 0 jeu · PUT · liste vidée ; 24 · accepté ; 25 · 422 | F | `ReferenceGamesTest::testZeroVingtQuatreEtVingtCinq` |
| F19-S06 | Erreurs | extension, doublon, identifiant inconnu · PUT · 422, état inchangé | F | `ReferenceGamesTest::testExtensionDoublonEtInconnuRefuses` |
| F19-S07 | Données | GET · aucun compte de possesseurs ni identifiant de membre | F | `ReferenceGamesTest::testLaReponseNeContientQueLesClesPrevues` |
| F19-S08 | États | jeu possédé et aimé · GET · `owned` et `liked` vrais pour lui seul | F | `ReferenceGamesTest::testOwnedEtLikedSontCeuxDuMembreConnecte` |
| F19-S09 | Rejeu | PUT identique deux fois · même liste | F | `ReferenceGamesTest::testRejouerLeMemePutDonneLeMemeEtat` |
| F19-S10 | Abus | 121 PUT dans l'heure · 429 | F | `ReferenceGamesTest::testLa121eEcritureEstRefusee` |
| F19-S11 | Intégrité | suppression d'un jeu · ligne supprimée ; doublon de `position` refusé en SQL | B | `ReferenceGamesTest::testCascadeEtPositionUniqueEnBase` |
| F19-S12 | Interface | écran d'édition · ajout, retrait, ordre au clavier, 390 px | UI | `ReferenceGamesPage.test.jsx` (4 tests) ; 390 px non vérifié au navigateur |

## Hors périmètre
- Le questionnaire côté membre (F20), le mode groupe (F24).
- Glisser-déposer, miniatures téléversées, images locales.
