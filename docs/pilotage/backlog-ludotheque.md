# Backlog — Ludothèque sans BGG ni MyLudo

Socle : F00 (taxonomie), inchangé, aucun écart nouveau.

## Lot 1 — Origine et protection (rien ne change côté joueur, sauf le message de détachement)
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F07 Origine des jeux possédés | S | F00 | — | validée |

## Lot 2 — Ajout et retrait
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F08 « Je l'ai » / « Je ne l'ai plus » | M | F07 | — | validée |

## Lot 3 — Page de construction
| Fiche | Taille | Dépend de | En parallèle avec | Statut |
|---|---|---|---|---|
| F09 Construire ma ludothèque | M | F08 | — | validée |

Les trois fiches se suivent : F07 pose la migration dont F08 dépend (`origin`, `/api/library`), F08 pose le bouton et l'API qu'utilise F09 ; aucune ne se parallélise.
