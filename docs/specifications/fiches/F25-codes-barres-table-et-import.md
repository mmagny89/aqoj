# F25 — Codes-barres : table de liens et alimentation par l'import MyLudo

Statut : validée (2026-12-16) · Taille : M · Dépend de : F00 (complément scan)

## Récit
En tant que membre, je veux que mon import MyLudo apprenne au site les codes-barres de mes boîtes, afin que les scans les reconnaissent.

## Règles de gestion
- **Lien validé** (`game_barcode`) : `code` (clé unique), `game_id` (supprimé avec le jeu), `source` (`association`, `myludo`, `admin`), date. Un code → un jeu ; un jeu → plusieurs codes.
- **Proposition** (`barcode_proposal`) : `code`, `game_id`, `user_id` (nul si issu d'un import ; mis à nul à la suppression du compte), date ; couple `code` + `game_id` unique. Traitée en F27.
- **Code normalisé** : chiffres seuls ; EAN-13 et EAN-8 gardés, UPC-A (12 chiffres) complété d'un zéro en tête ; clé de contrôle exacte. Tout autre contenu est ignoré sans bloquer la ligne. Plusieurs codes dans une cellule : chacun est pris.
- Le parseur lit la colonne `EAN` ; son absence n'est pas une erreur. **Nom et format à vérifier sur un export réel avant de coder.**
- `POST /api/myludo/analyze` rend les codes de chaque ligne ; `POST /api/myludo/import` accepte par élément, en option, `codes`, `title`, `subtitle`, `year` (10 codes au plus par élément).
- Import **de l'association** : lien validé d'emblée.
- Import **d'un membre** : lien validé si le serveur, en rejouant le rapprochement sur `title`, `subtitle` et `year`, trouve `matched` avec le même jeu ; sinon proposition à son nom.
- Un lien validé n'est **jamais** remplacé par un import : même jeu → rien ; autre jeu → proposition.
- Le même code sur deux jeux différents dans un même envoi : aucun lien validé, des propositions.
- Les propositions issues d'un import comptent dans la limite de 20 par jour et par membre ; au-delà elles sont abandonnées, l'import réussit.
- La ludothèque est importée comme aujourd'hui, avec ou sans codes.

## Critères d'acceptation
- [ ] La migration s'applique deux fois sans erreur, puis la suite complète passe
- [ ] Un import MyLudo avec `EAN` crée les liens ; sans la colonne, il se comporte comme avant
- [ ] Un lien validé ne change jamais par un import
- [ ] Une ligne rapprochée à la main par un membre ne crée qu'une proposition
- [ ] Un code à clé fausse n'est pas enregistré
- [ ] La page d'aide et `PrivacyPage` disent que les codes-barres des imports sont conservés

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F25-S01 | Nominal | export avec `EAN` · import d'une ligne reconnue · lien validé `myludo` | F | |
| F25-S02 | Nominal | admin · import association, ligne rapprochée à la main · lien validé `association` | F | |
| F25-S03 | Limites | UPC-A, EAN-8, deux codes, cellule vide, texte, clé fausse · normalisés ou ignorés | U | |
| F25-S04 | Erreurs | export sans colonne `EAN` · import inchangé | F | |
| F25-S05 | Droits | membre · `target=association` · 403, aucun lien | F | |
| F25-S06 | États | code déjà lié à A · import le rattache à B · A reste, proposition pour B | F | |
| F25-S07 | Intégrité | deux insertions du même code · la base n'en garde qu'une | B | |
| F25-S08 | Rejeu | même import deux fois · ni doublon ni erreur | F | |
| F25-S09 | Abus | `gameId` ne correspondant pas au titre · proposition seulement ; 21ᵉ proposition du jour abandonnée ; 11 codes · 400 | F | |
| F25-S10 | Données | compte supprimé · `user_id` nul ; rien de personnel dans les journaux | B | |
| F25-S11 | Interface | rapprochement MyLudo puis envoi · le front transmet codes, titre, année | UI | |

## Hors périmètre
- Scanner (F26), validation en admin (F27), scan en série (F28).
- Reprise des imports passés : un membre réimporte son fichier pour alimenter les liens.
