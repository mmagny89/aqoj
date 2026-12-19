# Cahier des charges — Voir les envies des autres membres (« À emmener »)

Statut : validée · Fiches F32 à F33 · Backlog : `pilotage/backlog-envies.md` · Demande du 2026-12-19.

## Problème
Un membre qui va jouer avec d'autres ne sait pas quels jeux de sa ludothèque feraient plaisir. Les envies (« J'aimerais jouer », verdict `want_to_play` de `game_feedback`) sont privées : seul leur auteur les voit (« Mes envies de jeu »).

## Faits constatés dans le code (2026-12-19)
- Envie = ligne `game_feedback` (`user_id`, `game_id`, `verdict = 'want_to_play'`), `GET /api/user/wishlist` (60 jeux au plus, pour soi seulement) ; enregistrer une partie retire l'envie.
- Le précédent de partage nominatif est F18 « Qui peut m'expliquer » : opt-in, nom affiché saisi (2 à 30 caractères, jamais l'e-mail), aucune liste par membre, plafond 20 noms, comptes actifs seulement (`ExplainerRepository::activeCondition`).
- La ludothèque du membre est `user_game`.

## Objectifs et critère de réussite
- Un membre qui l'accepte rend ses envies visibles des autres membres, sous un nom affiché.
- Chaque membre voit, parmi **les jeux de sa propre ludothèque**, ceux que d'autres membres aimeraient jouer, et qui.
- Critère : A active le partage et marque X ; B, qui possède X, voit « X — souhaité par A » dans « À emmener » ; A coupe le partage : X disparaît de chez B.

## Utilisateurs et rôles
Membres (`member`, `vip`) : partager, consulter. Anonymes : rien. Administrateurs : aucun droit particulier, pas de vue sur les envies d'autrui.

## Décisions (2026-12-19, Mylène)
- **Opt-in, privé par défaut** : réglage « Montrer mes envies aux autres membres », désactivé. Rien n'est exposé rétroactivement.
- **Nom affiché saisi**, comme F18 ; jamais l'e-mail ni `bggUsername`.
- **Où** : page dédiée « À emmener ». Pas de ligne sur la fiche du jeu ni de filtre par ludothèque de l'asso (non retenus).

## Périmètre
- Réglage de partage (activer avec un nom, modifier le nom, désactiver).
- Page « À emmener » : jeux de ma ludothèque souhaités par d'autres membres partageant, avec les noms.
- Page de confidentialité mise à jour.

## Hors périmètre
- Messagerie, notification, « j'emmène » / réservation, contact du membre.
- Partage au cas par cas (par jeu) ; envies de la ludothèque de l'asso ; ligne sur la fiche du jeu.
- Liste de toutes les envies d'un membre, recherche par membre.
- Changer la logique des envies ou des recommandations.

## Contraintes
- Aucun appel externe, tout se lit en base.
- Aucune énumération : pas d'endpoint par membre ; seuls les jeux **possédés par l'appelant** sont listés, donc on ne découvre pas les envies sur des jeux qu'on n'a pas.
- Mode `adhesion` : un compte expiré n'apparaît plus (même logique que F18).
- Migration : SQL à la main (`IF NOT EXISTS`) ; mode worker : aucun état de requête dans un service.
- Accessibilité : réglage au clavier avec libellé ; 390 px et bureau.

## Données personnelles
Nouvelle : nom affiché + lien « ce nom souhaite ce jeu » visible des autres membres. Base : consentement, retrait en un clic, suppression en cascade avec le compte. `PrivacyPage.jsx` à mettre à jour (et sa date `updated`).

## À trancher
- Où loger le réglage dans l'interface (« Mon compte » ou en tête de « Mes envies de jeu ») : proposé en tête de « Mes envies de jeu », là où l'on est quand on y pense ; à confirmer à la réalisation.
- Entrée de menu pour « À emmener » : proposé sous « Ma ludothèque ».
