# F21 — Assistant « Ce soir »

Statut : supprimée le 2026-12-18 (remplacée par F24 dans `/recommander`, voir `docs/pilotage/decisions.md`) · Taille : M · Dépend de : F00

## Récit
En tant que membre sur téléphone, je veux répondre à trois questions et recevoir trois jeux, afin de choisir quoi sortir sans régler de filtres.

## Règles de gestion
- Route front `/ce-soir`, une question par écran, plein écran mobile : **1. Combien êtes-vous ?** (1 à 8, « 8 ou plus » = 8) · **2. Combien de temps ?** (30 min · 1 h · 2 h · peu importe) · **3. Quelle ambiance ?** (voir ci-dessous). Un fil « question 2 sur 3 », retour possible, focus placé sur le titre à chaque écran.
- Valeurs pré-remplies depuis la table enregistrée du membre (`user_preference`) ; l'assistant **ne l'écrit pas**.
- **Ambiances** (clé envoyée à l'API : `mood`), correspondance côté serveur dans une constante de `RecommendationService` (jamais en React) : `calme` = Stratégie, Enquête · `rires` = Ambiance, Rapide, Familial · `ensemble` = Coopératif · `peu_importe` = aucun filtre de famille. Valeur inconnue : 400. Les libellés lisibles sont : « Calme et réflexion », « Rires et ambiance », « Tous ensemble », « Peu importe ».
- **Aucune nouvelle logique de recommandation** : `GET /api/games/recommendation` accepte `mood` en plus de ses paramètres actuels (`players`, `maxTime`, `scope`) ; les familles de l'ambiance deviennent un filtre de genre (au moins une). Périmètre par défaut : `scope=library` (ludothèque de l'asso et des membres), avec lien « Chercher dans tout le catalogue ».
- Résultat : **trois jeux** (les trois premiers de la liste classée, jeux de base seulement) en cartes `GameCard` avec « Idéal à N », « Pourquoi ce jeu ? » et la durée. Bouton « Trois autres idées » (les trois suivants parmi la première page de 30, puis fin de liste), « Recommencer ».
- Moins de trois résultats : on montre ceux qu'il y a, avec « Élargir la recherche » (retire l'ambiance, puis passe en catalogue). Aucun résultat : message clair, « Recommencer ».
- Retours (`FeedbackButtons`) disponibles sur les cartes ; un jeu écarté disparaît et est remplacé par le suivant.
- Point d'entrée : bouton « Choisir pour ce soir » sur l'accueil. `/recommander` reste le mode expert, lien « Plus de réglages » qui reprend les réponses dans l'adresse.
- Aucun état de requête dans un service ; aucune donnée personnelle nouvelle ; réponses dans l'adresse (pas de stockage).

## Critères d'acceptation
- [x] Trois réponses aboutissent à trois cartes, sans autre action
- [x] L'ambiance `ensemble` ne renvoie que des jeux de famille Coopératif ; `peu_importe` n'ajoute aucun filtre
- [x] `mood=xyz` : 400
- [x] Les réponses ne modifient pas `user_preference`
- [x] « Trois autres idées » rend trois jeux différents ; épuisé : message de fin
- [x] Moins de trois résultats : « Élargir la recherche » les complète ; aucun résultat : message et « Recommencer »
- [x] Un jeu marqué « Pas intéressé » est remplacé sans recharger la page
- [x] 390 px : aucun débordement horizontal, cibles ≥ 44 px, retour au clavier et au bouton Précédent du navigateur
- [x] « Plus de réglages » ouvre `/recommander` avec joueurs, durée et genres repris

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F21-S01 | Nominal | 3 réponses · résultat · 3 cartes | UI | CeSoirPage.test.jsx |
| F21-S02 | Nominal | `mood=ensemble&scope=library` · API · jeux coopératifs seulement | F | CeSoirMoodTest |
| F21-S03 | Limites | `mood=peu_importe` · aucun filtre de famille | F | CeSoirMoodTest |
| F21-S04 | Erreurs | `mood=xyz` · 400 | F | CeSoirMoodTest |
| F21-S05 | États | réponses données · préférences relues · inchangées | F/UI | CeSoirMoodTest, CeSoirPage.test.jsx |
| F21-S06 | Limites | 2 résultats · « Élargir » · liste complétée ; 0 · message | UI | CeSoirPage.test.jsx |
| F21-S07 | Rejeu | « Trois autres idées » jusqu'à épuisement · aucun doublon, message de fin | UI | CeSoirPage.test.jsx |
| F21-S08 | États | retour arrière · réponses conservées | UI | CeSoirPage.test.jsx |
| F21-S09 | Données | jeu écarté · remplacé, jamais reproposé | UI | CeSoirPage.test.jsx |
| F21-S10 | Interface | 390 px et bureau, clavier, focus au titre | UI | recette navigateur 390 px et bureau (pas de test automatique) |
| F21-S11 | Droits | anonyme · 401 | F | CeSoirMoodTest |

## Hors périmètre
- Mémoriser les réponses, historique des soirées, réglage du nombre de résultats.
- Nouveaux poids de similarité (reporté, F06).

## Écarts constatés à la livraison
- Des `families`/`verbs` explicites priment sur `mood` (la réponse rend alors `moodFamilies: null`).
- La réponse de l'API porte `moodFamilies` pour que « Plus de réglages » (`/recommander?genres=`) reprenne les genres sans correspondance côté React ; `RecommendationPage` lit `?genres=`.
- Pas de parcours Playwright dédié : `@smoke` seulement.
