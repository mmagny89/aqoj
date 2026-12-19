# F30 — Noter et changer sa note sur la fiche d'un jeu

Statut : livrée (develop, 2026-12-18) · Taille : S · Dépend de : F29

## Récit
En tant que membre, je veux noter un jeu depuis sa fiche et pouvoir la changer ou la supprimer si je me suis trompé afin de dire ce que j'en pense.

## Règles de gestion
- Bloc « Ma note » sur la fiche, pour un membre connecté, jeu possédé ou non, à côté des notes existantes. Un anonyme ne le voit pas.
- Saisie en **10 étoiles sur deux rangées de 5** (1 à 5, puis 6 à 10), demi-étoiles comprises. Une étoile mesure au moins 44 px : toucher une étoile pose sa valeur entière (7) ; toucher de nouveau l'étoile choisie la passe à la demi-valeur (6,5), un troisième toucher revient à l'entière. Au clavier, un groupe de choix unique : flèches ± 0,5, Début 1, Fin 10. Étoiles pleines, demies et vides distinguées par la forme, pas par la seule couleur ; valeur annoncée en texte (« Ma note : 7,5 sur 10 ») ; sans note : « Pas encore noté ».
- Choisir une valeur l'enregistre aussitôt (F29) ; la valeur choisie remplace l'ancienne sans recharger la page.
- Note importée : affichée avec son origine (« importée de MyLudo ») ; la remplacer la remplace à l'affichage, l'import d'origine reste en base.
- Bouton « Supprimer ma note » quand une note saisie existe, sans confirmation (geste réversible : on la repose). La fiche revient à la note importée si elle existe, sinon à « Pas encore noté ». Une note seulement importée se remplace ; elle ne se supprime pas ici.
- Échec de l'enregistrement : l'ancienne valeur revient, avec un message. Plafond atteint : message dédié.
- Nom de la note distinct de « Note BGG » et de l'avis sur une partie.

## Critères d'acceptation
- [x] Un membre pose, puis change, sa note sur la fiche ; elle est retrouvée après rechargement
- [x] Un demi-point se pose (7,5) et s'affiche « 7,5 sur 10 »
- [x] Une note saisie se supprime ; la note importée, s'il y en a une, redevient visible
- [x] Un jeu non possédé se note de la même façon
- [x] Une note importée est visible et remplaçable
- [x] Un échec rend l'ancienne valeur et le dit
- [x] Anonyme : aucun sélecteur
- [x] À 390 px, sans débordement, cibles ≥ 44 px, utilisable au clavier, valeur annoncée en texte
- [x] Aide, `CHANGELOG` et `frontend/CLAUDE.md` à jour

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F30-S01 | Nominal | fiche sans note · clic 7 · « 7 sur 10 », retrouvé au rechargement | UI | `f30-noter-fiche.spec.ts` (réussi) |
| F30-S02 | États | note 7 · clic 4 · « 4 sur 10 » | UI | `f30-noter-fiche.spec.ts` (réussi) |
| F30-S03 | Limites | étoiles 1 et 10 ; un toucher sur la 7e · 7, deux · 6,5, trois · 7 ; flèches ± 0,5 ; 0,5 impossible sous 1 | UI | `GameRating.test.jsx` (réussi) |
| F30-S08 | États | note saisie 4, import 7,5 · « Supprimer » · 7,5 importée ; sans import · « Pas encore noté » | UI | `GameRating.test.jsx`, `f30-noter-fiche.spec.ts` (réussis) |
| F30-S04 | Erreurs | échec réseau · ancienne valeur et message | UI | `GameRating.test.jsx`, `f30-noter-fiche.spec.ts` (réussis) |
| F30-S05 | Droits | anonyme · pas de bloc | UI | `GameDetailPage.test.jsx` (réussi) |
| F30-S06 | Données | note importée 7,5 · affichée avec son origine | UI | `GameRating.test.jsx`, `GameDetailPage.test.jsx` (réussis) |
| F30-S07 | Interface | 390 px et bureau, clavier | UI | `f30-noter-fiche.spec.ts` (réussi à 390 px et au bureau ; rendu vu dans Chrome au bureau) |
| F30-S09 | Données | note saisie sur un jeu joué · retour « j'ai aimé » / « bof » recalculé ; suppression · note importée reprend la main | API | `GameRatingTest.php` (réussi) |

## Hors périmètre
- Supprimer une note seulement importée ; note sur les cartes de listes.
