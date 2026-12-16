# F26 — Scanner une boîte

Statut : livrée (develop), essai sur iPhone et Android à faire · Taille : M · Dépend de : F25, F00 (complément scan)

## Récit
En tant que membre, je veux scanner le code-barres d'une boîte afin d'ouvrir la fiche du jeu sans taper son titre.

## Règles de gestion
- Route front `/scanner`, membres connectés ; accès depuis le menu principal et la recherche.
- La caméra s'ouvre à la demande (bouton « Activer la caméra »), caméra arrière ; elle est coupée dès qu'un code est lu, à la sortie de la page et quand l'onglet est masqué.
- Lecture de EAN-13, EAN-8 et UPC-A seulement, avec la bibliothèque de F00, chargée à l'ouverture de la page.
- Champ **« Saisir les chiffres »** toujours visible ; même normalisation et même clé de contrôle que F25.
- `GET /api/barcodes/{code}` : le jeu du lien validé (fiche courte) ; 404 si inconnu ; 422 si le code est invalide ; 401 anonyme. Aucun appel à BGG.
- Code connu : ouverture directe de la fiche du jeu.
- Code inconnu : « Boîte inconnue », le code lu, la recherche de jeux. Choisir un jeu envoie `POST /api/barcodes/{code}/proposals {gameId}` puis ouvre sa fiche.
- La proposition ne crée aucun lien validé. Déjà proposée (même code, même jeu) : succès sans doublon. Code validé entre-temps : 409, la fiche du jeu validé est proposée.
- 20 propositions par jour et par membre (compteur commun avec F25) ; au-delà, 429 avec un message, la fiche s'ouvre quand même.
- Caméra refusée, absente ou bibliothèque non chargée : message en clair, la saisie reste utilisable.
- Essai sur téléphone : serveur de développement en HTTPS sur le réseau local, activé à la demande, certificat jamais committé, procédure dans `README.docker.md`. **À vérifier : Safari sur iPhone accepte-t-il la caméra avec ce certificat ?** La CSP se vérifie sur le build servi par Caddy, pas sur Vite.

## Critères d'acceptation
- [ ] Un code connu ouvre la bonne fiche, par la caméra et par la saisie
- [ ] Un code inconnu permet de choisir un jeu et crée une proposition
- [ ] La caméra est coupée après lecture et en quittant la page (témoin éteint)
- [ ] Aucune image n'est envoyée au serveur, aucune requête vers un domaine tiers
- [ ] Aucune violation CSP dans la console
- [ ] La page est utilisable sans caméra, au clavier, à 390 px et sur bureau
- [ ] Essai réel réussi sur iPhone (Safari) et Android (Chrome)
- [ ] Aide, `PrivacyPage`, `README.md`, `CHANGELOG` à jour

## Scénarios de test
| ID | Angle | Étant donné · Quand · Alors | Niveau | Test |
|---|---|---|---|---|
| F26-S01 | Nominal | code lié · lecture · fiche du jeu | UI |`ScannerPage.test.jsx`, `BarcodeScanTest`, `f26-scanner.spec.ts` |
| F26-S02 | Nominal | code inconnu · choix d'un jeu · proposition au nom du membre, fiche ouverte | F, UI |`BarcodeScanTest`, `f26-scanner.spec.ts` |
| F26-S03 | Limites | UPC-A saisi · trouve le lien en EAN-13 | F |`BarcodeScanTest` |
| F26-S04 | Erreurs | clé fausse, lettres · 422 et message ; jeu inexistant · 422 | F |`BarcodeScanTest` |
| F26-S05 | Erreurs | caméra refusée ou absente · message, saisie utilisable | UI |`ScannerPage.test.jsx`, `f26-scanner.spec.ts` |
| F26-S06 | Droits | anonyme · 401 sur les deux routes | F |`BarcodeScanTest` |
| F26-S07 | États | code validé entre lecture et proposition · 409 | F |`BarcodeScanTest` |
| F26-S08 | Rejeu | double clic · une seule proposition | F |`BarcodeScanTest` |
| F26-S09 | Abus | 21ᵉ proposition du jour · 429 | F |`BarcodeScanTest` |
| F26-S10 | Données | ni code ni identifiant de membre dans les journaux applicatifs | F |`BarcodeScanTest` |
| F26-S11 | Interface | résultat annoncé en texte, cibles ≥ 44 px, caméra coupée au départ de la page | UI |`ScannerPage.test.jsx`, `f26-scanner.spec.ts` |

## Hors périmètre
- Validation des propositions (F27), scan en série (F28), lecture hors ligne.
- Lampe torche, zoom, choix de la caméra, lecture depuis une photo.
