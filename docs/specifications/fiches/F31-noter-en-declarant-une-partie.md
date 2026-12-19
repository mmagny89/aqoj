# F31 — Noter le jeu en déclarant une partie

Statut : livrée (develop, 2026-12-18) · Taille : S · Dépend de : F29, F30

## Récit
En tant que membre, quand je déclare une partie, je veux noter le jeu joué s'il ne l'est pas encore, tout en donnant mon avis sur la partie, afin de ne rien saisir deux fois.

## Règles de gestion
- Deux questions distinctes dans le formulaire (fiche d'un jeu et « Mes parties ») : « Note du jeu » (1 à 10) et « Votre avis sur la partie » (👍/👎, inchangé, facultatif).
- « Note du jeu » n'apparaît que si le jeu n'a **pas de note effective** (F29) : ni saisie, ni importée. Si le membre change de jeu dans « Mes parties », le champ suit le jeu choisi. Jeu déjà noté : le formulaire l'indique (« Vous l'avez noté 7 sur 10 ») et ne propose rien ; la note se change sur la fiche (F30).
- Même saisie que F30 (10 étoiles sur deux rangées, demi-étoiles).
- Facultative : une partie se déclare sans noter le jeu.
- `POST /api/sessions` accepte `gameRating` (de 1 à 10 par demi-point, facultatif). Le serveur l'écrit dans `game_rating` **seulement si le jeu n'a pas de note effective** ; sinon il l'ignore, sans erreur (course entre deux onglets). Valeur invalide : 422, la partie n'est pas créée.
- Partie et note sont enregistrées ensemble, ou aucune ; le plafond de débit des parties s'applique.
- `game_session.rating` (👍/👎), l'import des parties MyLudo et la suppression d'une partie ne changent pas ; supprimer une partie ne supprime pas la note du jeu.
- Les préférences sont recalculées (note ou partie aimée).

## Critères d'acceptation
- [x] Jeu sans note : le champ « Note du jeu » est proposé, et la partie déclarée avec 8 fixe la note à 8 sur la fiche
- [x] Jeu déjà noté (saisie ou importée) : le champ n'est pas proposé, la note ne change pas
- [x] Un envoi forcé de `gameRating` sur un jeu déjà noté est ignoré
- [x] L'avis 👍/👎 sur la partie reste indépendant : partie aimée + jeu noté 4, ou l'inverse
- [x] Partie sans note du jeu : enregistrée, jeu non noté
- [x] `gameRating` invalide : 422, aucune partie ni note créées
- [x] 390 px et bureau, clavier, valeurs annoncées en texte ; aide, `CHANGELOG`, `README.md`, `PrivacyPage` (date) à jour

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F31-S01 | Nominal | jeu non noté · partie avec `gameRating` 8 et avis 👍 · note 8, partie 👍 | F | `SessionRatingTest.php` (réussi) |
| F31-S02 | États | jeu noté 6 · partie avec `gameRating` 9 · note restée 6, partie créée | F | idem (réussi) |
| F31-S03 | Limites | `gameRating` 1, 7.5, 10 acceptés ; 0, 11, 7.3, "x" · 422 sans partie | F | idem (réussi) |
| F31-S04 | Nominal | sans `gameRating` · partie créée, jeu non noté | F | idem (réussi) |
| F31-S05 | Intégrité | échec d'écriture de la note · aucune partie | F | idem (réussi) |
| F31-S06 | Interface | fiche, jeu non noté · champ présent ; jeu noté · message sans champ | UI | `f31-partie-note.spec.ts`, `GameDetailPage.test.jsx` (réussis) |
| F31-S07 | Interface | « Mes parties », changement de jeu · le champ suit le jeu | UI | idem (réussi) |
| F31-S08 | Rejeu | double clic sur « Enregistrer » · une partie, une note | UI | `GameDetailPage.test.jsx`, `SessionsPage.test.jsx` (réussis) |
| F31-S09 | Interface | 390 px, clavier | UI | `f31-partie-note.spec.ts`, `GameDetailPage.test.jsx` (réussis) |

## Hors périmètre
- Changer la note d'un jeu déjà noté depuis le formulaire ; note par partie ; import des parties.
