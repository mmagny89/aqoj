# F14 — Résumé en 30 secondes

Statut : livrée · Taille : M · Dépend de : F00 (F01, F04, F06 livrées)

## Récit
En tant que membre, je veux lire en quelques secondes à quoi ressemble un jeu et s'il me plaira, afin de décider sans lire la règle.

## Règles de gestion
- Service `App\Service\GameSummary` (sans état, mode worker), gabarit PHP, **aucune IA, aucun appel externe**. Texte en français, calculé à la lecture à partir des colonnes de `Game` ; rien n'est stocké.
- Morceaux, dans l'ordre, chacun omis si sa donnée manque : familles grand public (3 au plus) · « N à M joueurs (idéal à K) » (`bestPlayers`) · durée (`playingTime` > 0) · « dès X ans » (`minAge`) · niveau · phrase de verbes (`ActionVerbs::summary`, 2 au plus : « On y pose des tuiles et on gère ses ressources. »).
- Niveau d'après `complexity` : > 0 et ≤ 2 « Facile » ; > 2 et ≤ 3 « Intermédiaire » ; > 3 « Expert » ; 0 = aucun niveau.
- Phrase finale « Ça plaira si vous avez aimé X » : X = jeu aimé du membre (avis positif `game_feedback` ou ludothèque noté) le plus proche du jeu courant par la similarité F06, seuil mini à fixer sur les données ; sinon jeu proche très connu (voisin le mieux classé `bggRank`) ; sinon phrase omise. Seule cette phrase dépend du membre.
- Aucun appel BGG ; aucun jeu écarté d'une liste faute de résumé. Résumé vide = bloc non rendu.
- API : champ `summary` (`{text, similarTo: {id, name}|null}`) dans `GET /api/games/{id}` ; affiché sous le titre de la fiche (`GameDetailPage.jsx`), texte seul.

## Critères d'acceptation
- [x] Un jeu complet donne un résumé avec tous les morceaux, dans l'ordre
- [x] Un jeu non enrichi (complexité 0, durée 0) donne un résumé sans niveau ni durée, sans « 0 »
- [x] Un jeu sans aucune donnée exploitable n'affiche pas de bloc
- [x] Les seuils 2 et 3 sont tranchés par les bornes (2 = Facile, 3 = Intermédiaire)
- [x] La phrase finale cite un jeu aimé du membre et proche ; sans match, un jeu proche connu ; anonyme impossible (accès membres) mais aucun jeu aimé = repli
- [x] Deux membres voient le même résumé hors phrase finale
- [x] Aucun appel réseau ni BGG pendant la requête (test avec client HTTP interdit)
- [x] Fiche vue à 390 px et bureau, texte sans débordement

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F14-S01 | Nominal | jeu complet · résumé · tous les morceaux | U | Unit/GameSummaryTest |
| F14-S02 | Limites | complexité 0, durée 0 · résumé · morceaux omis | U | Unit/GameSummaryTest |
| F14-S03 | Limites | complexité 2,0 / 2,01 / 3,0 / 3,01 · niveau · Facile / Intermédiaire / Intermédiaire / Expert | U | Unit/GameSummaryTest (bornes) |
| F14-S04 | Limites | aucune donnée · résumé · absent | U | Unit + Functional/GameSummaryTest |
| F14-S05 | Nominal | membre ayant aimé un voisin · phrase finale · ce jeu | F | Functional/GameSummaryTest::testLaPhraseFinaleCiteLeJeuAimeProche |
| F14-S06 | États | membre sans jeu aimé proche · phrase finale · voisin connu ; aucun voisin · omise | F | Functional/GameSummaryTest::testRepliSurLeVoisinConnuPuisPhraseOmise |
| F14-S07 | Droits | deux membres · même jeu · résumés identiques hors phrase finale | F | Functional/GameSummaryTest::testDeuxMembresVoientLeMemeResumeHorsPhraseFinale |
| F14-S08 | Intégrité | requête · aucun appel externe | F | Functional/GameSummaryTest::testAucunAppelBggEtAucunResumeSansDonnee |
| F14-S09 | Interface | 390 px et bureau · lisible, sans débordement | UI | Vitest + Chrome (iframe 390 px, bureau) |

## Hors périmètre
- Résumé sur les cartes de liste (fiche seulement).
- Rédaction par modèle de langage.
