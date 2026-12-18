# F29 — Notes des jeux : table, note effective et API

Statut : livrée (develop, 2026-12-18) · Taille : M · Dépend de : F00

## Récit
En tant que membre, je veux que ma note d'un jeu (de 1 à 10) soit enregistrée, même si je n'ai pas le jeu, afin qu'elle serve mes recommandations.

## Règles de gestion
- Table `game_rating (user_id, game_id, rating NUMERIC(3,1), created_at, updated_at)`, clé primaire (`user_id`, `game_id`), `ON DELETE CASCADE` sur les deux clés étrangères, `CHECK (rating BETWEEN 1 AND 10 AND rating * 2 = floor(rating * 2))`. Migration SQL à la main, `IF NOT EXISTS`.
- **Note effective** = `game_rating.rating` si elle existe, sinon `user_game.bgg_user_rating`, sinon aucune. Une seule vue SQL `user_game_rating_effective (user_id, game_id, rating)` la porte ; les lecteurs la prennent, aucun ne refait la règle.
- `PUT /api/games/{id}/rating` `{rating}` : nombre de 1 à 10 par demi-point (7, 7.5), crée ou remplace ; réponse `{rating, source}` (`source` : `member`). Hors plage, pas multiple de 0,5 ou chaîne : 422. Jeu inconnu : 404. Anonyme : 401. Plafond de 120 écritures par heure et par membre : 429 avec `Retry-After`.
- `DELETE /api/games/{id}/rating` : supprime la note saisie ; réponse `{rating, source}` de la note qui reste (la note importée, `source` : `import`, ou `rating: null`). Rien à supprimer : 204 sans erreur. Mêmes 401, 404 et 429 ; les goûts sont recalculés.
- La fiche d'un jeu (`GET /api/games/{id}`) renvoie `myRating` (note effective, ou `null`) et `myRatingSource` (`member`, `import`, ou `null`). `bggUserRating` reste servi tant que le front l'emploie.
- Lecteurs passés à la note effective : `UserGameRepository::getBggUserRatings`, `UserPreferenceService` (familles et catégories : un jeu noté mais non possédé compte comme un jeu noté, sans le point de possession), `RecommendationService`, `GameRepository` et `ContextFilters` (« déjà joué » = noté), `AccountController` (export), `AdminStatsController` (le compte des notes). Les préférences sont recalculées après une écriture.
- `user_game.bgg_user_rating` n'est jamais modifiée par cette fonctionnalité ; un import ne touche pas `game_rating`.

## Critères d'acceptation
- [x] `PUT` crée puis remplace la note, 7,5 compris ; la base refuse seule 0, 11, 7,3 et NULL
- [x] `DELETE` supprime la note saisie et rend la note importée, ou aucune
- [x] Un jeu non possédé peut être noté et n'entre pas dans la ludothèque
- [x] Une note saisie prime sur la note importée ; sans note saisie, la note importée est renvoyée
- [x] Rejouer un import MyLudo ne change pas une note saisie
- [x] Une note ≥ 6 sur un jeu non possédé fait monter ses familles dans les goûts ; < 5 ne les fait pas monter
- [x] La note d'un membre n'apparaît jamais dans une réponse destinée à un autre
- [x] La note part avec la suppression du compte et figure dans l'export

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F29-S01 | Nominal | membre · PUT 8 puis PUT 6 · une ligne, valeur 6 | F | `GameRatingTest.php` |
| F29-S02 | Limites | PUT 1, 7.5 et 10 · acceptés ; 0, 10.5, 7.3, "8" · 422 | F | `GameRatingTest.php` (✓) |
| F29-S03 | Intégrité | insertion SQL de 0, 11, 7.3 · refusée par la base | B | `GameRatingTest.php` (✓) |
| F29-S04 | États | note importée 7,5 puis note saisie 4 · effective 4 ; sans saisie · 7,5 | F | `GameRatingTest.php` (✓) |
| F29-S05 | Rejeu | import rejoué · note saisie intacte | F | `GameRatingTest.php` (✓) |
| F29-S06 | Droits | anonyme · 401 ; fiche d'un autre membre · aucune note exposée | F | `GameRatingTest.php` (✓) |
| F29-S07 | Abus | 121 écritures en une heure · 429 | F | `GameRatingTest.php` (✓) |
| F29-S08 | Données | suppression du compte · lignes supprimées ; export · note présente | F | `GameRatingTest.php` (✓) |
| F29-S10 | États | note saisie 4 sur un jeu importé 7,5 · DELETE · effective 7,5 ; sans import · aucune ; DELETE répété · 204 | F | `GameRatingTest.php` (✓) |
| F29-S09 | Nominal | jeu non possédé noté 9 · familles favorisées dans les goûts | F | `UserPreferenceServiceTest.php` (✓) |

## Hors périmètre
- Interface (F30, F31).
