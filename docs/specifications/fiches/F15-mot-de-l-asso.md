# F15 — Mot de l'asso

Statut : validée · Taille : S · Dépend de : F13, F14

## Récit
En tant qu'animateur, je veux écrire un mot court sur un jeu coup de cœur, afin que les membres sachent ce que l'asso en pense.

## Règles de gestion
- Colonne `game.association_note` (texte nul, 280 caractères au plus, contrainte `CHECK` en base), migration SQL à la main.
- Écriture : `PUT /api/games/{id}/association-note` réservé à `ROLE_ANIMATOR` (admin inclus) ; texte brut, espaces rognés ; chaîne vide ou `null` = suppression. Jamais interprété comme HTML.
- Lecture : champ `associationNote` dans `GET /api/games/{id}` pour tout membre ; affiché sous le résumé avec la mention « Le mot de l'asso » ; absent = rien. Animateur : un petit formulaire sur la fiche (modifier / supprimer).
- Plafond d'écriture par animateur comme les autres écritures (120 par heure, décision du 2026-12-15).
- Mot sur une extension : refusé (jeu de base seulement).

## Critères d'acceptation
- [ ] Un animateur enregistre, modifie et supprime un mot ; un membre ordinaire reçoit 403
- [ ] 280 caractères acceptés, 281 refusés (422), y compris par la base
- [ ] Le mot s'affiche échappé (`<b>` reste du texte)
- [ ] Sans mot, aucun bloc ni mention
- [ ] Refusé sur une extension
- [ ] Le formulaire n'apparaît qu'aux animateurs et admins ; 390 px et bureau vérifiés

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F15-S01 | Nominal | animateur · PUT · mot visible sur la fiche | F | AssociationNoteTest::testAnimateurEnregistreEtMembreLit |
| F15-S02 | Droits | membre · PUT · 403 | F | AssociationNoteTest::testMembreOrdinaireRecoit403 |
| F15-S03 | Limites | 280 / 281 caractères · 200 / 422 | F | AssociationNoteTest::testLimite280Et281 |
| F15-S04 | Intégrité | INSERT de 281 caractères en SQL · refusé | B | AssociationNoteTest::testLaBaseRefuse281Caracteres |
| F15-S05 | Abus | `<script>` dans le mot · rendu en texte | F/UI | AssociationNoteTest::testLeHtmlEstConserveCommeTexte ; GameDetailPage.test.jsx |
| F15-S06 | États | mot vidé · champ `null`, bloc absent | F | AssociationNoteTest::testSuppressionParChaineVideOuNull ; GameDetailPage.test.jsx |
| F15-S07 | Erreurs | extension · 422 | F | AssociationNoteTest::testRefuseSurUneExtension |
| F15-S08 | Interface | animateur vs membre · formulaire présent / absent | UI | GameDetailPage.test.jsx (formulaire animateur / membre) |

## Hors périmètre
- Historique des versions du mot, mot par plusieurs animateurs, mise en forme.
