# F09 — Page « Construire ma ludothèque »

Statut : livrée (mergée dans develop le 2026-12-15 ; contrôle final à faire) · Taille : M · Dépend de : F08

## Récit
En tant que nouveau membre, je veux cocher rapidement les jeux que je possède parmi ceux que connaissent déjà l'association et les autres membres, ou les chercher, afin de remplir ma ludothèque en quelques minutes sur mon téléphone.

## Règles de gestion
- Route front `/ludotheque/construire` (lien depuis la ludothèque vide, l'import et le menu du compte). Aucune route nouvelle hors `/api` : pas de changement de Caddy ni de Vite.
- `GET /api/library/suggestions?page=N` : 24 jeux par page, **jeux de base seulement**, hors jeux déjà possédés par l'appelant. Ordre : d'abord les jeux de la ludothèque de l'association, par nombre décroissant de membres qui les possèdent ; puis les autres, même tri. Champs : fiche courte du jeu et `owners` (nombre de membres).
- **Seuil d'anonymat** : un jeu possédé par moins de 3 membres n'est jamais classé selon ce compte (il garde `owners: null`) ; un jeu de la ludothèque de l'association est proposé même sous le seuil. Aucun nom de membre, aucun identifiant. Le comptage exclut l'appelant.
- Chaque carte de la grille : « Je l'ai » (F08). Cocher ne quitte pas la page, la carte passe à l'état possédé sans disparaître avant le rechargement de la page suivante ; compteur « N jeux dans ma ludothèque ».
- **Recherche avec ajout en série** : champ de recherche (`/api/games/search`, jeux de base et extensions), résultats avec le même bouton, la saisie et la liste restent en place après un ajout.
- Aucun appel à BGG hors la recherche existante (repli déjà borné, cache 24 h).
- Emplacement réservé au futur scan du code-barres (§7) : rien d'affiché tant que cette fiche n'existe pas.
- Un membre avec 0 jeu possédé et 0 saisie voit un texte d'accueil de deux phrases, pas une page vide.
- Page, aide et `README.md` mis à jour ; `PrivacyPage` seulement si une donnée change (aucune ici : le dire dans la décision).

## Critères d'acceptation
- [ ] La grille propose 24 jeux, sans jeu déjà possédé ni extension
- [ ] Les jeux de l'association passent avant les autres ; l'ordre suit le nombre de membres
- [ ] Aucun jeu n'est classé d'après un compte inférieur à 3 membres, aucun nom n'est exposé
- [ ] Cocher 5 jeux de suite ne recharge pas la page et met le compteur à jour
- [ ] La recherche permet d'ajouter plusieurs résultats sans perdre la saisie
- [ ] Page utilisable à 390 px, au clavier, sans débordement horizontal
- [ ] Aucun appel à BGG pour la grille

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F09-S01 | Nominal | membre neuf · ouverture · 24 jeux, ceux de l'association en tête | F | LibrarySuggestionsTest::testLaGrilleRend24JeuxEtCeuxDeLAssociationPassentEnPremierSelonLeNombreDeMembres ; BuildLibraryPage.test : « ajoute la page suivante… » |
| F09-S02 | Limites | jeu possédé par 2 membres · `owners` nul, pas classé sur ce compte | F | LibrarySuggestionsTest::testUnJeuPossedeParDeuxMembresNEstPasClasseSurCeCompte |
| F09-S03 | Limites | tous les jeux déjà possédés · grille vide avec message | F | LibrarySuggestionsTest::testQuandToutEstDejaPossedeLaGrilleEstVide ; BuildLibraryPage.test : « affiche un message quand il n’y a plus rien à cocher » |
| F09-S04 | Nominal | jeu possédé par l'appelant · absent de la grille | F | LibrarySuggestionsTest::testUnJeuPossedeParLAppelantEstAbsent |
| F09-S05 | Nominal | extension possédée par des membres · absente de la grille | F | LibrarySuggestionsTest::testUneExtensionNEstJamaisProposee |
| F09-S06 | Droits | anonyme · 401 ; réponse sans nom ni identifiant de membre | F | LibrarySuggestionsTest::testAnonymeRecoit401 ; testLaReponseNeContientNiNomNiIdentifiantDeMembre |
| F09-S07 | Données | réponse · aucun champ permettant d'identifier un membre | F | LibrarySuggestionsTest::testLaReponseNeContientNiNomNiIdentifiantDeMembre |
| F09-S08 | Limites | page au-delà de la dernière · liste vide, `hasMore` faux | F | LibrarySuggestionsTest::testUnePageAuDelaDeLaDerniereEstVide |
| F09-S09 | Rejeu | même jeu coché deux fois · une seule ligne, compteur exact | UI | BuildLibraryPage.test : « garde un compteur exact… » ; LibraryOwnershipTest (F08-S03) pour la ligne unique |
| F09-S10 | Interface | cocher 5 jeux en série · pas de rechargement, compteur à jour, 390 px et bureau | UI | BuildLibraryPage.test : « coche cinq jeux de suite… » (390 px et bureau : à vérifier à la main) |
| F09-S11 | Interface | recherche puis ajout de 3 résultats · saisie conservée, clavier, cibles ≥ 44 px | UI | BuildLibraryPage.test : « permet d’ajouter trois résultats… » (clavier, 44 px : à vérifier à la main) |
| F09-S12 | Erreurs | échec de l'API à un ajout · la carte revient à l'état précédent avec un message | UI | BuildLibraryPage.test : « remet la carte dans son état… » |

## Hors périmètre
- Scan du code-barres (§7) ; questionnaire par jeux repères (§4) ; statistiques de parties.
