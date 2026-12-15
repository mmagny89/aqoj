# F18 — Qui peut m'expliquer ?

Statut : validée · Taille : M · Dépend de : F00 (ludothèque F07–F09 livrée)

## Récit
En tant que membre, je veux voir qui est volontaire pour m'expliquer un jeu, afin de le découvrir avec quelqu'un plutôt qu'avec la règle ; en tant que possesseur, je veux choisir d'être affiché ou non.

## Règles de gestion
- Table `explainer` (`user_id`, `game_id`, `created_at`), clé unique (`user_id`, `game_id`), clés étrangères `ON DELETE CASCADE`. Migration à la main.
- Opt-in par jeu : case « Je veux bien expliquer ce jeu », **décochée par défaut**, proposée seulement si le jeu est dans sa ludothèque (`user_game`). `PUT`/`DELETE /api/games/{id}/explain`, plafond de 120 écritures par heure et par membre.
- Retirer le jeu de sa ludothèque (« Je ne l'ai plus », nettoyage de ludothèque, suppression du compte) supprime le volontariat.
- Lecture : `GET /api/games/{id}` renvoie `explainers` : pseudos des volontaires **actifs** (compte avec adhésion valide, F11/F12), sans e-mail, sans identifiant interne, sans nombre de possesseurs ; le membre ne se voit pas lui-même dans la liste mais voit l'état de sa propre case. Aucune liste globale ni recherche par membre.
- Tri alphabétique ; 20 pseudos au plus puis « et N autres ».
- Aucun contact intégré : seulement la liste. Rien de personnel dans les journaux.
- `PrivacyPage.jsx` : volontariat décrit (base : consentement, retrait en un clic) ; date `updated`.

## Critères d'acceptation
- [ ] Posséder un jeu n'affiche jamais le membre : seul le volontariat l'affiche
- [ ] Case absente pour un jeu non possédé ; cochée puis décochée : le pseudo disparaît
- [ ] « Je ne l'ai plus » retire le volontariat dans la même opération
- [ ] Un compte expiré ou supprimé n'apparaît plus
- [ ] La réponse ne contient ni e-mail ni id d'utilisateur ; énumération impossible (pas d'endpoint par membre)
- [ ] Rejeu du PUT sans doublon ; 121ᵉ écriture de l'heure refusée
- [ ] Suppression du compte : lignes `explainer` supprimées
- [ ] 390 px et bureau, case accessible au clavier avec libellé

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F18-S01 | Nominal | possesseur · coche · autre membre voit son pseudo | F | |
| F18-S02 | Droits | possesseur non volontaire · fiche d'un autre · absent | F | |
| F18-S03 | Droits | jeu non possédé · PUT · 403/422 | F | |
| F18-S04 | États | volontaire · « Je ne l'ai plus » · volontariat supprimé | F | |
| F18-S05 | États | volontaire dont l'adhésion a expiré · fiche · absent | F | |
| F18-S06 | Rejeu | double PUT · une ligne | F | |
| F18-S07 | Intégrité | doublon (user, game) en SQL · refusé ; suppression du compte · cascade | B | |
| F18-S08 | Données | réponse JSON · aucun e-mail ni id | F | |
| F18-S09 | Abus | 121 écritures · refus | F | |
| F18-S10 | Limites | 0 volontaire · bloc absent ; 25 · 20 + « et 5 autres » | F/UI | |
| F18-S11 | Interface | 390 px et bureau, clavier | UI | |

## Hors périmètre
- Messagerie, rendez-vous, notification au volontaire, liste « mes jeux à expliquer » globale.
