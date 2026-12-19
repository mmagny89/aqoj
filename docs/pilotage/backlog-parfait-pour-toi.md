# Backlog — « Parfait pour toi »

Socle : F00, inchangé. Aucun écart avec la bibliothèque : pas de service tiers, pas de variable d'environnement, CSP inchangée (images du CDN de BGG déjà autorisées). Seul ajout d'exploitation : la purge nocturne de F22 dans `MainSchedule` (`docker compose restart worker` après déploiement).

## Lot 1 — Jeux repères
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F19 Jeux repères | M | F00, F13 | F21 (fichiers distincts) | livrée |
| F20 Questionnaire « Lesquels as-tu aimés ? » | M | F19, F09 | — | livrée |

F19 puis F20 se suivent (même API, même grille). F20 touche `HomePage.jsx` (invitations) : à suivre, pas en parallèle de F23.

## Lot 2 — Assistant « Ce soir »
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F21 Assistant « Ce soir » | M | F00 | F19 (lot 1), pas F20 (`HomePage.jsx`) | supprimée (2026-12-18) |

F21 touche `RecommendationService` (paramètre `mood`) : à suivre avant F24.

## Lot 3 — Recommandation signée
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F22 Envoi | M | F13, F15, F11/F12 | lot 2 (fichiers distincts, sauf `GameDetailPage.jsx` : rien d'autre ne le touche ici) | livrée |
| F23 Réception | S | F22 | — | livrée |

F22 puis F23 se suivent (même table, migration, planificateur). F23 touche `HomePage.jsx` : après F20 et F21.

## Lot 4 — Recommandation de groupe
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F24 Recommandation de groupe | M | F19, F20, F21 | — | livrée |

Dernier lot : réutilise la grille (F20) et le moteur (F21). À trancher en recette : coefficients 0,6 / 0,4 et seuil 25.
