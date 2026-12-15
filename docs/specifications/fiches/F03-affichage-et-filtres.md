# F03 — Affichage, filtres et goûts

Statut : validée · Taille : M · Dépend de : F01, F02, F04, F06

## Récit
En tant que membre, je veux des filtres et des étiquettes en langage courant, avec les mécaniques précises repliées, afin de trouver un jeu sans connaître le vocabulaire des spécialistes.

## Règles de gestion
- Fiche, cartes, recherche, recommandations, ludothèque : n'affichent que familles grand public et univers.
- Filtres avancés **repliés par défaut** : les 13 verbes d'action, en libellés courants, accessibles au clavier, bouton avec `aria-expanded`.
- `frontend/src/utils/engelstein.js` et son test sont remplacés par un module des verbes ; `AdminMechanicsPage` lit F04.
- Formulaire de goûts (`TasteForm`) : propose les huit familles grand public (six au plus, règle actuelle).
- `FILTER_THEMES`, `FILTER_TYPES` et `groupCategories` (`categories.js`) sont remplacés par les univers.
- Un jeu sans famille : rien d'affiché, pas de « inconnu » intrusif.

## Critères d'acceptation
- [ ] Aucune fiche, carte ni page de recherche n'affiche un verbe hors filtres avancés et résumé ; aucune clé Engelstein dans le front
- [ ] Les filtres avancés sont repliés au chargement, s'ouvrent au clavier
- [ ] Aucun libellé de période historique (Guerre de Corée…) n'apparaît
- [ ] 390 px : pas de débordement horizontal, cibles ≥ 44 px ; bureau : même parcours
- [ ] Aucune information portée par la seule couleur ou l'emoji

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F03-S01 | Nominal | fiche d'un jeu coopératif · ouverture · « Coopératif » visible, aucun « Coopération » Engelstein | UI | |
| F03-S02 | États | filtres avancés · clavier Entrée · dépliés, `aria-expanded=true` | UI | |
| F03-S03 | Nominal | formulaire de goûts · 7ᵉ choix · refusé, message clair | UI | |
| F03-S04 | Rejeu | double clic sur un filtre · état cohérent | UI | |
| F03-S05 | Interface | 390 px, 5 pages · aucun débordement | UI | |
| F03-S06 | Interface | admin mécaniques · liste « à classer » lisible à 390 px | UI | |

## Hors périmètre
- Résumé en 30 secondes (TODO §3).
