# Cahier des charges — Scan du code-barres des boîtes

Statut : validé (2026-12-16) · Source : `TODO.md` §7 · Autres chantiers : leur propre cahier.

## Problème
Devant une boîte (soirée, boutique, étagère), un membre doit taper le titre pour retrouver le jeu. L'export MyLudo porte une colonne `EAN` que l'import ignore : aucun lien code-barres → jeu n'existe.

## Faits constatés dans le code (2026-12-16)
- `App\MyLudo\CsvParser` ne lit pas `EAN`. L'import est en deux temps : analyse, puis envoi par le front des couples `gameId` / `rating`.
- Le Caddyfile envoie `Permissions-Policy: camera=()` : la caméra est interdite au site, à passer en `camera=(self)`.
- La CSP (`script-src 'self'`, pas de `wasm-unsafe-eval`) impose une bibliothèque de lecture auto-hébergée (choix : F00, complément).
- `BuildLibraryPage.jsx` réserve l'emplacement du bouton (F09).
- **À vérifier avant réalisation** : nom et format réels de la colonne `EAN`, et son taux de remplissage (pas d'export sous la main).

## Objectifs et critère de réussite
- Scanner une boîte connue ouvre sa fiche.
- Remplir sa ludothèque en scannant les boîtes les unes après les autres.
- Critère : sur iPhone (Safari) et Android (Chrome), 10 boîtes connues ajoutées en moins de 3 minutes.

## Utilisateurs
- Membres (`member`, `vip`) : scanner, proposer un lien pour une boîte inconnue.
- Administrateurs : valider, refuser, corriger ou retirer les liens.

## Périmètre
- Table code-barres → jeu (plusieurs codes possibles par jeu : éditions, langues ; un code → un seul jeu validé).
- Alimentation par la colonne `EAN` des imports MyLudo (membres et association).
- Lecture par la caméra, dans le navigateur.
- **Saisie des chiffres à la main** si la caméra est refusée, absente ou ne lit pas.
- Mode « fiche » : le scan ouvre la fiche du jeu (résumé, vidéo, « ça te plairait ? », jeux similaires : déjà sur la fiche).
- Mode « série » sur « Construire ma ludothèque » : scan, « Je l'ai », boîte suivante.
- Boîte inconnue : le membre cherche le jeu et l'ouvre aussitôt ; le lien ne vaut pour les autres qu'après validation.
- File de validation dans l'administration.
- Aide du site, `PrivacyPage`, `README.md`, `CHANGELOG`, `app/CLAUDE.md`, `frontend/CLAUDE.md`.

## Hors périmètre
- Source externe de codes-barres (API commerciale, UPCitemdb…) : aucun appel externe. BGG ne fournit pas d'EAN dans son API.
- Reconnaissance de la boîte par photo.
- Lecture hors ligne (TODO §8).
- Mémoriser quelle édition possède un membre.

## Contraintes
- L'image de la caméra reste sur l'appareil : ni envoyée, ni enregistrée.
- Aucun appel à BGG pendant la requête (hors repli existant de la recherche).
- Bibliothèque de lecture chargée seulement à l'ouverture du scanner.
- Migration SQL écrite à la main (`IF NOT EXISTS`).
- Accessibilité : résultat annoncé en texte (pas seulement un bip ou une couleur), cibles ≥ 44 px, tout faisable sans caméra.
- **La caméra exige HTTPS** : sans préproduction, l'essai sur un vrai téléphone n'est pas possible tel quel (certificat local). À prévoir pour la recette.

## Données personnelles
Nouveau : l'auteur d'une proposition de lien (pour la modération). Effacé à la validation ou au refus, et à la suppression du compte. Un code-barres n'est pas une donnée personnelle.

## Décisions (2026-12-16)
1. **Confiance dans les imports** (les couples viennent du navigateur, donc falsifiables). Lien actif d'emblée pour l'import de l'association et pour une ligne de membre reconnue automatiquement et revérifiée par le serveur ; rapprochement manuel d'un membre → file de validation ; un import ne remplace jamais un lien validé (conflit → file).
2. **Débit** : 20 propositions de lien par jour et par membre.
3. **Essai sur téléphone** : HTTPS sur le réseau local, sans attendre la préproduction.
