# F04 — Verbes d'action (remplacent les familles Engelstein)

Statut : livrée (lot 1, mergée dans develop le 2026-12-15 ; recette de lot faite) · Taille : M · Dépend de : F00

## Récit
En tant qu'administratrice, je veux classer chaque mécanique BGG brute dans un verbe d'action parmi treize (ou aucun) afin que tout le site parle le même langage simple, sans passer par un modèle de spécialistes.

## Règles de gestion
- Treize verbes (`taxonomie-correspondance.md` §4) : `ouvriers`, `paquet`, `moteur`, `territoires`, `cartes`, `encheres` (structurants), `tuiles`, `deplacement`, `ressources`, `chance`, `bluff`, `equipe`, `adresse`. Liste fermée en code, libellé en langage courant porté par le serveur (un seul endroit, exposé à l'API).
- Table `mechanic_mapping` : `engelstein_family` devient `action` (nullable = neutre) ; deux attributs à part : `solo` et `campagne`, posés sur le jeu, pas sur un verbe. Colonne `is_central_capable` supprimée (remplacée par la liste des structurants).
- Le contenu initial vient du §4 de la table de correspondance (204 mécaniques + 9 absentes).
- Une mécanique inconnue n'écarte rien : neutre, listée dans l'admin « à classer ».
- Un jeu porte ses verbes triés par nombre de mécaniques correspondantes ; verbes structurants en premier à égalité. `scoring`, `solo` et `legacy` n'existent plus comme verbes.
- Admin (`AdminMechanicMappingController`, `AdminMechanicsPage`) : une seule liste mécanique → verbe, avec les mécaniques « à classer » en tête, et le nombre de jeux touchés.
- Fonction rendant les deux premiers verbes d'un jeu, en libellés courants (sert au résumé du TODO §3).

## Critères d'acceptation
- [ ] Les 213 mécaniques connues ont un verbe, un attribut ou « neutre » explicite
- [ ] Une mécanique BGG absente de la table apparaît dans « à classer » et ne change aucun verbe
- [ ] Un jeu *Worker Placement* + *Trading* rend `ouvriers` puis `ressources`
- [ ] Un jeu *Solo / Solitaire Game* a l'attribut `solo` et aucun verbe pour cela
- [ ] Changer le verbe d'une mécanique en admin recalcule les jeux concernés (commande de F05)
- [ ] Les routes admin répondent 401 à l'anonyme et 403 à un joueur (`AdminRoutesGuardTest`)
- [ ] Les clés Engelstein ne subsistent nulle part dans la table, l'API ni l'admin

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F04-S01 | Nominal | deux mécaniques de verbes différents · calcul · deux verbes ordonnés | U | |
| F04-S02 | Limites | quatre verbes · résumé · deux au plus | U | |
| F04-S03 | Erreurs | mécanique inconnue · calcul · ignorée, listée « à classer » | U | |
| F04-S04 | Droits | `PUT` admin · joueur 403, anonyme 401 | F | |
| F04-S05 | Intégrité | clé de verbe hors liste · refusée (contrainte ou validation) | B | |
| F04-S06 | Rejeu | même `PUT` deux fois · aucun effet de bord | F | |
| F04-S07 | Données | mécanique `Semi-Cooperative Game` seule · aucun verbe, jeu non coopératif | U | |

## Hors périmètre
- Migration des colonnes de `game` et des usages (F05, F06), affichage joueur (F03).
