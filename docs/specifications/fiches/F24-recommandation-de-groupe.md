# F24 — Recommandation de groupe

Statut : livrée · Taille : M · Dépend de : F19, F20 (grille de jeux repères), F21 (moteur et filtres de contexte)

## Récit
En tant que membre, je veux décrire les personnes présentes par quelques jeux qu'elles aiment, afin d'obtenir des jeux qui plaisent à tout le monde sans connaître les comptes des autres.

## Règles de gestion
- Route front `/groupe`. Le membre figure toujours (profil connecté, éventuellement vide) ; il ajoute 1 à **8 invités** (« Invité 1 »…), chacun décrit par **1 à 6 jeux repères aimés**, choisis dans la grille F19 (le même composant que F20, sans écriture). Aucun nom de membre, aucune recherche de compte.
- `POST /api/games/group-recommendation` `{guests: [{gameIds: [int…]}…], players?, maxTime?, scope?}` (en `POST` : rien dans l'adresse ni les journaux d'accès). 1 à 8 invités, 1 à 6 jeux de base par invité, identifiants existants ; sinon 422. 60 appels par heure et par membre.
- **Rien n'est stocké ni journalisé** : ni les invités, ni leurs jeux. Le corps de la requête n'entre dans aucun journal applicatif.
- Profil d'un invité : calculé en mémoire par le **même constructeur de profil** que celui d'un membre (familles et verbes des jeux aimés, comme `played_liked`). Profil du membre : le sien (goûts déclarés, déduits, retours).
- **Score d'un jeu** = `0,6 × moyenne + 0,4 × minimum` des scores de similarité individuels des présents (constantes dans le code, à ajuster en recette). Aucun présent n'est ignoré ; un profil vide compte pour tous les jeux comme neutre (il ne pénalise personne).
- **Exclusions** (toutes concernent le membre seul) : jeux avec un verdict `not_interested` ou `played_meh`, jeux déjà joués (verdict `played_*` ou partie enregistrée) ; les jeux de ses invités ne sont pas exclus (inconnus). Extensions exclues.
- **Bonus** : jeux de la ludothèque de l'asso d'abord, puis de la ludothèque du membre ; jamais d'autres membres, jamais leurs noms.
- **Contexte** : `players` par défaut = 1 + nombre d'invités (jouable), `maxTime` facultatif, mêmes règles que `ContextFilters` ; `scope` par défaut `library`.
- Réponse : 20 jeux au plus, chaque carte avec `fit` (« Idéal à N ») et l'étiquette « Plaît à tout le monde » quand le minimum atteint 50 (relevé de 25 à 50 en recette) ; aucun score ni détail par invité n'est rendu.
- Interface : bouton « On joue à plusieurs ? » de `/recommander` (`/groupe` y redirige), dans une fenêtre « Valider » / « Annuler ». Retour sur les jeux disponible. « Recommencer » vide l'état. Aucune persistance, pas même `localStorage`.
- `PrivacyPage.jsx` : une phrase (invités éphémères, rien conservé), date `updated`.

## Critères d'acceptation
- [x] 2 invités décrits par des jeux repères : des jeux sont rendus, sans les jeux écartés ou déjà joués par le membre
- [x] Les jeux de l'asso passent avant les autres à score proche (bonus)
- [x] Aucune table ni ligne créée par l'appel ; aucun invité ni identifiant de jeu dans les journaux
- [x] 0 invité, 9 invités, 0 ou 7 jeux par invité, identifiant inconnu, extension : 422
- [x] Membre sans profil : le résultat vient des invités seuls
- [x] Un invité à profil vide ne fait pas disparaître tous les jeux
- [x] « Plaît à tout le monde » présent seulement si le minimum atteint 50
- [x] La réponse ne contient aucun score, aucun nom de membre, aucun possesseur
- [x] 61ᵉ appel de l'heure : 429 ; anonyme : 401
- [x] 390 px et bureau, ajout et retrait d'invité au clavier, aucun débordement horizontal

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F24-S01 | Nominal | membre + 2 invités · POST · ≤ 20 jeux, ceux déjà joués par le membre absents | F | `GroupRecommendationTest` |
| F24-S02 | Nominal | invités aimant des jeux coopératifs · résultat · jeux coopératifs en tête | F | `GroupRecommendationTest` |
| F24-S03 | Données | appel · aucune écriture en base, journaux sans invités | F | `GroupRecommendationTest` |
| F24-S04 | Limites | 1 et 8 invités acceptés ; 0 et 9 · 422 ; 6 jeux acceptés, 7 · 422 | F | `GroupRecommendationTest` |
| F24-S05 | Erreurs | identifiant inconnu, extension, doublon dans un invité · 422 | F | `GroupRecommendationTest` |
| F24-S06 | États | membre sans profil · résultat issu des invités ; invité vide · neutre | F | `GroupRecommendationTest` |
| F24-S07 | Nominal | jeu de l'asso et jeu hors asso à score proche · le premier devant | F | `GroupRecommendationTest` |
| F24-S08 | Données | réponse JSON · pas de score, de nom de membre, de possesseur | F | `GroupRecommendationTest` |
| F24-S09 | Abus | 61 appels · 429 | F | `GroupRecommendationTest` |
| F24-S10 | Droits | anonyme · 401 | F | `GroupRecommendationTest` |
| F24-S11 | États | `players` par défaut = 1 + invités ; `maxTime` filtre | F | `GroupRecommendationTest` |
| F24-S12 | Interface | ajout/retrait d'invités, grille au clavier, « Recommencer », 390 px | UI | `GroupPage.test.jsx`, `f24-groupe.spec.ts` |

## Hors périmètre
- Groupe de comptes de membres, sauvegarde d'un groupe, nombre de présents au-delà de 9, explication par invité.

## Choix faits à la réalisation (à trancher en recette)
- Similarité individuelle = part du profil (4 verbes ou familles au plus) portée par le jeu ; « Plaît à tout le monde » à 50 = deux clés sur quatre.
- Profil vide : hors de la moyenne et du minimum.
- Bonus : +10 jeu de l'asso, sinon +5 jeu de la ludothèque du membre.
