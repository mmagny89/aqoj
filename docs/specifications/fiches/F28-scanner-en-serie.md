# F28 — Scanner en série pour construire sa ludothèque

Statut : livrée (develop, 2026-12-16 ; essai téléphone à faire) · Taille : S · Dépend de : F26 (et F08, F09 livrées)

## Récit
En tant que membre, je veux scanner mes boîtes les unes après les autres afin de remplir ma ludothèque en quelques minutes.

## Règles de gestion
- Bouton « Scanner mes boîtes » sur « Construire ma ludothèque », à l'emplacement réservé ; même composant de lecture que F26, ouvert dans la page.
- Code reconnu : carte du jeu avec « Je l'ai » (F08) ; **rien n'est ajouté sans ce geste**. La caméra reste active pour la boîte suivante.
- Le même code, resté devant l'objectif, n'est pas relu tant qu'un autre n'a pas été lu ou pendant 3 secondes.
- Jeu déjà possédé : la carte le dit, sans doublon.
- Code inconnu : recherche et choix du jeu comme en F26 (proposition), avec « Je l'ai » sur le jeu choisi, sans quitter la page.
- Liste des boîtes scannées pendant la séance et compteur « N jeux dans ma ludothèque » ; rien n'est conservé après avoir quitté la page.
- Fermer le scanner coupe la caméra.
- Plafond de débit de l'ajout : celui de F08.

## Critères d'acceptation
- [ ] Trois boîtes scannées à la suite sont ajoutées sans recharger la page ni rouvrir la caméra
- [ ] Aucun jeu n'est ajouté sans « Je l'ai »
- [ ] Une boîte laissée devant l'objectif n'est pas listée deux fois
- [ ] Une boîte inconnue peut être identifiée et ajoutée sans quitter la page
- [ ] La grille et la recherche de F09 fonctionnent comme avant
- [ ] 10 boîtes connues ajoutées en moins de 3 minutes sur iPhone et Android
- [ ] Utilisable à 390 px, résultat annoncé en texte ; aide et `CHANGELOG` à jour

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F28-S01 | Nominal | code connu · lecture puis « Je l'ai » · jeu ajouté, compteur à jour | UI | `BuildLibraryPage.test.jsx`, `f28-scan-serie.spec.ts` |
| F28-S02 | Limites | jeu déjà possédé · scan · signalé, pas de doublon | UI | idem, `BarcodeScanTest.php` |
| F28-S03 | Rejeu | même code lu en continu · une seule entrée | U, UI | `scanRepeat.test.js`, Vitest, `f28-scan-serie.spec.ts` |
| F28-S04 | Erreurs | échec de l'ajout · carte revenue à l'état précédent avec message | UI | Vitest, `f28-scan-serie.spec.ts` |
| F28-S05 | Nominal | code inconnu · choix puis « Je l'ai » · proposition et ajout | UI | Vitest ; UI : cas accepté seulement |
| F28-S06 | Interface | fermeture · caméra coupée ; saisie des chiffres seule · même résultat | UI | Vitest, `f28-scan-serie.spec.ts` |

## Hors périmètre
- Ajout automatique, ajout à la ludothèque de l'association, édition possédée.
