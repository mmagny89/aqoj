# F16 — Vidéos de règles : import et rapprochement

Statut : validée · Taille : M · Dépend de : F00

## Récit
En tant qu'association, je veux que les vidéos LudoChrono soient importées et rattachées aux jeux sans intervention, afin que la fiche propose la règle en vidéo.

## Règles de gestion
- Table `rule_video` : `youtube_id` (unique), `title`, `published_at`, `game_id` (nul tant que non rapproché), `match_status` (`auto` · `pending` · `manual` · `detached`), `fetched_at`. Migration à la main.
- Service unique `App\Video\YoutubePlaylistClient` : seul appelant de la YouTube Data API (`playlistItems.list`, 50 par page), clé `YOUTUBE_API_KEY` et playlist `LUDOCHRONO_PLAYLIST_ID` en variables d'environnement (secrets, jamais committées, ajoutées aux `.dist` et au workflow). Verrou propre, cadence mesurée, **jamais pendant une requête de joueur**.
- Commande `app:videos:sync` : premier passage complet, puis passe hebdomadaire planifiée dans `MainSchedule` (`VIDEOS_SYNC_CRON`) ; `docker compose restart worker` après modification. Quota : un échec de quota ou de clé arrête la passe sans rien effacer et alerte `ALERT_EMAIL` ; enregistrement dans `job_run` (compteurs, sans clé).
- Rapprochement : titre sans préfixe « Ludochrono - », normalisé (sans accents, casse, ponctuation). Égal au nom normalisé d'**un seul** jeu de base (hors extension, `isExpansion = false`) → `auto`. Zéro ou plusieurs candidats → `pending`.
- Une vidéo par jeu : si plusieurs vidéos pointent le même jeu, la plus récente (`published_at`) reste rattachée, les autres passent `pending`, sans choix au hasard à égalité de date.
- Un rattachement `manual` ou `detached` n'est **jamais** réécrit par une passe suivante.
- Vidéo supprimée côté YouTube : conservée, marquée indisponible, non affichée.
- Aucun appel YouTube hors de ce service ; la clé n'apparaît dans aucun journal ni message d'erreur.

## Critères d'acceptation
- [ ] Une playlist simulée de N vidéos crée N lignes, sans doublon à la passe suivante
- [ ] Titre égal à un seul jeu de base : `auto` ; deux candidats ou aucun : `pending`
- [ ] Une extension homonyme n'est jamais candidate
- [ ] Deux vidéos pour un jeu : la plus récente reste, l'autre `pending`
- [ ] Un rattachement `manual` / `detached` survit à une nouvelle passe
- [ ] Quota dépassé ou clé invalide : rien effacé, alerte, `job_run` sans la clé
- [ ] Aucun appel YouTube lors d'une requête HTTP de joueur (client simulé interdit hors commande)

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F16-S01 | Nominal | playlist de 3 vidéos · sync · 3 lignes | F | `VideosSyncTest::testUnePlaylistDeTroisVideosCreeTroisLignes` |
| F16-S02 | Rejeu | sync deux fois · pas de doublon | F | `VideosSyncTest::testRejouerLaPasseNeCreePasDeDoublon` |
| F16-S03 | Nominal | titre « Ludochrono - Azul » · rapprochement · jeu Azul `auto` | U/F | `TitleNormalizerTest::testLePrefixeLudochronoEstRetire, VideosSyncTest::testUnTitreEgalAUnSeulJeuDeBaseEstRattacheEnAuto` |
| F16-S04 | Limites | accents, casse, ponctuation · mêmes candidats | U | `TitleNormalizerTest::testLesVariantesDeGraphieDonnentLaMemeCle` |
| F16-S05 | Limites | deux jeux de même nom · `pending` | F | `VideosSyncTest::testDeuxJeuxDeMemeNomLaissentLaVideoEnAttente` |
| F16-S06 | Limites | homonyme extension · ignoré | F | `VideosSyncTest::testUneExtensionHomonymeEstIgnoree` |
| F16-S07 | États | deux vidéos, un jeu · la plus récente rattachée | F | `VideosSyncTest::testLaPlusRecenteResteRattachee` |
| F16-S08 | États | `manual` puis nouvelle passe · inchangé | F | `VideosSyncTest::testUnRattachementManuelOuDetacheSurvitALaPasseSuivante` |
| F16-S09 | Erreurs | 403 quota · rien effacé, alerte | F | `VideosSyncTest::testUnQuotaDepasseNEffacePasLaTableEtAlerte` |
| F16-S10 | Données | échec · journal et `job_run` sans clé | F | `VideosSyncTest::testAucuneTraceNePorteLaCle` |
| F16-S11 | Intégrité | `youtube_id` en double en SQL · refusé | B | `VideosSyncTest::testUnYoutubeIdEnDoubleEstRefuseParLaBase` |

## Hors périmètre
- Affichage et file admin (F17), vidéos hors LudoChrono, téléchargement, sous-titres.
