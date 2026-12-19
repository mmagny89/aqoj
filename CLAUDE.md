# À quoi on joue ?

Plateforme de découverte et de recommandation de jeux de société, alimentée par BoardGameGeek (BGG). Beaucoup de membres n'ont pas de compte BGG (leur ludothèque est sur MyLudo, sans API) : ne jamais supposer une collection BGG ; l'import MyLudo passe par l'export CSV, et les goûts déclarés servent de profil. Dépôt `mmagny89/aqoj`, API Symfony + front React en headless, même origine.
- Résumés chargés selon le dossier : `app/CLAUDE.md` (back), `frontend/CLAUDE.md` (front). Fonctionnalités et procédures d'exploitation (tâches planifiées, import CSV) : `README.md` ; infrastructure : `README.docker.md`.

## État
- **Local seulement** : ni préproduction ni production en service. Les fichiers `compose.staging.yml`, `compose.prod.yml` et `outils/` sont prêts ; il reste à préparer le serveur (Traefik, secrets) puis à poser les variables de dépôt `DEPLOIEMENT_PROD` et `DEPLOIEMENT_STAGING` (valeur `oui`) pour activer les déploiements du workflow.
- Symfony 8.2 (API en contrôleurs, Doctrine, PostgreSQL 18) sur FrankenPHP en mode worker ; React 19 + Vite + Tailwind v4 en headless, même origine.

## Infrastructure — règle qui fait autorité
- `.claude/rules/stack-conventions.md` prime pour Docker, `.env`, nommage, ports et déploiement. Ne pas la reformuler ici. `.claude/` est ignoré par git (copie de `../claude/subagent/`).
- Modifier le stack : agents `symfony-docker` (socle) et `stack-env-config` (overrides, `.dist`, CI). Régénérer : `.claude/scripts/setup-symfony.sh --shared-server --headless --same-origin` — à lancer dans un dossier vide nommé `aqoj` puis à fusionner à la main : le projet a ajouté un service `worker` (planificateur BGG) et un service `libretranslate` (traduction des descriptions, absent du manifeste : écart signalé dans `README.docker.md`), des variables `BGG_*_CRON`, `TRANSLATE_CRON`, `LIBRETRANSLATE_URL`, `ALERT_EMAIL`, `JWT_SECRET`, `BGG_TOKEN`, `REGISTRATION_MODE`, `EDJ_URL`, `AQOJ_PARTAGE_SECRET` et un job `frontend` dans le workflow et, dans `compose.yml`, l'ancre `x-journaux` (rotation des journaux Docker : 3 × 10 Mo par service, accès Caddy et IP compris).
- Un défaut dans un fichier issu de `.claude/scripts` ou `.claude/resources` se corrige aussi à la source, dans le dépôt voisin `../claude` (`subagent/`).
- Aucun code applicatif à la racine : PHP dans `app/`, React dans `frontend/`.

## Commandes
Toujours par la clé de service (`php`, `node`, `worker`, `database`), jamais par le nom de conteneur (`aqoj-dev-php`).
- Démarrer : `docker compose --profile frontend up -d --wait` (`make up`) ; sans `--profile frontend` : API seule.
- Console : `docker compose exec php php bin/console <commande>` (`make console cmd="…"`).
- Contrôles : `make check` (portes de la CI rejouées en environnement vierge par `outils/ci-local.sh`, puis audit, lint, tests et build du front) ; `make hooks` active le hook `pre-push` qui le lance (contournement exceptionnel : `SKIP_CHECKS=1 git push`) ; `make test-only T=<fichier>` ou `F=<filtre>` pendant le développement ; `make sauvegarde` écrit un `pg_dump` dans `~/Sauvegardes/aqoj` et le restaure dans une base jetable pour prouver qu'il se relit ; `make sauvegarde-jeux` ne sauve que le catalogue (`game` enrichi, `mechanic_mapping`, `theme_mapping`, `reference_game`) dans `~/Sauvegardes/aqoj/catalogue`, restauration en en-tête de `outils/sauvegarde-jeux.sh`.
- Qualité : `make qualite` = `make stan` (PHPStan niveau 6) + `make test` (PHPUnit en `APP_ENV=test` puis Vitest) + `make lint` (ESLint).
- Paquet PHP : `docker compose exec php composer require <paquet>` (pas de Flex : aucune recette ne s'applique, `config/bundles.php` et la configuration s'écrivent à la main) ; paquet JS : `docker compose --profile frontend exec node npm install <paquet>`.
- Migration : `doctrine:migrations:migrate` ; les migrations sont du SQL écrit à la main (`IF NOT EXISTS`) et `doctrine:schema:validate` signale un écart ancien (colonne `user_game.bgg_user_rating` hors entité, identifiants, index) : ne pas « corriger » en lançant `schema:update`, qui supprimerait des colonnes en service.
- Base de test : `docker compose exec -e APP_ENV=test php sh -c 'php bin/console doctrine:database:create --if-not-exists && php bin/console doctrine:migrations:migrate -n'`.
- Comptes : `app:invitation:create "<libellé>" --role=member|vip --uses=N --until=AAAA-MM-JJ [--dispense]`, `app:user:role <e-mail> member|vip`, `app:user:admin <e-mail> [--revoke]`.
- BGG : `app:translate:descriptions [--limit=N] [--dry-run]` (traduction des descriptions, aussi planifiée toutes les 10 min), `app:bgg:enrich-pending --mode=pending|resync --limit=N`, `app:bgg:sync-new`, `app:import:catalogue <fichier> --source=bgg` (import CSV ; `app:bgg:import-csv` en est le dépôt ZIP planifié) ; planifiés par le `worker` (`debug:scheduler`, `docker compose logs -f worker`, et `docker compose restart worker` après toute modification de `MainSchedule` ou d'une commande planifiée).
- Contrôles du stack : `.claude/scripts/check-stack.sh` (statique), `.claude/scripts/check-gouvernance.sh`, `.claude/scripts/verify-stack.sh symfony` (réel).
- Build de prod local : `COMPOSE_FILE=compose.yml TARGET=prod docker compose build php` (jamais via `compose.dev.yml`).
- Jamais `docker compose down --volumes` sur un environnement portant des données.

URLs de dev : front `http://localhost:5173` (Vite, proxifie `/api`), API `https://localhost/api` (certificat local), e-mails Mailpit `http://localhost:8025`.

## Conventions
- PHP/Symfony : skills `symfony-coding-standards`, `phpstan-analysis`, `phpunit-testing-standards` ; React : `react-jsx-coding-standards`, `react-testing-standards`, `tailwind-css-standards` ; accessibilité `web-accessibility-a11y` ; sécurité `web-security-checklist` ; CI `ci-pipeline-standards` (`.github/workflows/qualite.yml`) ; schéma `database-standards`.
- Commits : `git-commit-conventions` — Conventional Commits en français, aucune mention d'IA (ni co-auteur, ni pied de page généré), y compris dans les PR.
- Toute nouvelle règle métier : son résumé dans le `CLAUDE.md` du dossier concerné.

## Branches
- `develop` reçoit le travail ; `main` ne reçoit que du validé. Une branche par tâche : `feat/*`, `fix/*`, `docs/*`, `refactor/*`, `chore/*`.
- Ne jamais pousser `develop`, `main` ni une branche : donner la commande, l'utilisatrice pousse.

## Pages légales
- Identité (association Envie de Jouer : RNA, SIRET, siège, présidente), hébergeur (Hostinger International Ltd., Larnaca) et contact : valeurs par défaut de `frontend/src/legal.js`, d'après `enviedejouer89.fr/mentions-legales`, modifiables dans ce fichier (les `VITE_*` ne passent pas dans l'image de production, voir `README.md`). E-mails transactionnels : Brevo, sous-traitant.
- `PrivacyPage.jsx` décrit des faits du code : durées (session 8 h / 30 j dans `JwtService`, limiteurs de débit, purge des jetons à 7 j et des `job_run` à 90 j) et journaux plafonnés (`x-journaux`). Toute modification de l'un met l'autre à jour, et la date `updated` des deux pages.

## Invariants
- **Aucun appel externe pendant une requête de lecture.** Exception bornée (F11) : `App\Membership\AdhesionClient` appelle le site d'edj **uniquement** à l'inscription (`POST /api/auth/register`, mode `adhesion`) et au rattachement (`POST /api/account/membership`), par un appel signé de serveur à serveur (5 s au plus), jamais dans une lecture ; ni numéro ni e-mail d'adhésion dans les journaux, e-mail d'adhésion jamais stocké. Les revérifications d'expiration passent par le planificateur (F12).
- **Aucun appel à BGG pendant la requête d'un joueur**, sauf trois exceptions bornées : l'import de sa collection, le premier enrichissement d'une fiche encore vide (un essai par jour et par jeu), le repli de la recherche textuelle (mis en cache 24 h). Tout le reste passe par le planificateur.
- Seul `App\Service\BggApiService` appelle BGG (cadence 5 s en CLI, 20 identifiants au plus par appel) ; les tâches BGG prennent `BggJobLock`.
- Images des jeux servies par le CDN de BGG, jamais copiées ; mention « Powered by BGG » avec lien retour obligatoire (pied de page).
- **Anti-robot** : ALTCHA (preuve de travail auto-hébergée, aucun service tiers) protège `POST /api/auth/login|register|forgot-password` : `App\Security\Captcha` signe un défi (`GET /api/auth/captcha`, 5 min, PBKDF2 20 000 itérations), le widget le résout et renvoie `altchaPayload` ; un défi ne sert qu'une fois (empreinte gardée dans `cache.app`) ; refus = 422 `captcha_failed`, après les limiteurs. Secret `ALTCHA_HMAC_SECRET` : défini en dev par `compose.dev.yml`, vide dans les tests (désactivé) ; hors production, vide = désactivé ; en production, vide = tout est refusé (échec fermé : poser le secret avant de déployer, `openssl rand -hex 32`). `GET /api/auth/registration` rend `captcha` (booléen). `resend-verification` et `reset-password` n'ont pas de captcha. Aucune exception de CSP : script, feuille et workers sont servis par nous.
- Mode worker FrankenPHP : aucune propriété de service ne porte l'état d'une requête (hors le cache de lecture de `MechanicFamilyResolver`, invalidé par l'administration, et la cadence de `BggApiService`).

## Pièges d'environnement
- Caddy (dans l'image PHP) ne route vers PHP que `/api`, `/_profiler`, `/_wdt`, `/bundles/` : une route Symfony hors de ces préfixes s'ajoute dans `docker/php/Caddyfile` **et** `frontend/vite.config.js`.
- Après modification de `docker/php/**` : `docker compose up -d --build --wait`.
- Un changement de version majeure de PostgreSQL ne relit pas l'ancien volume : sauvegarder (`pg_dump -Fc`), recréer le volume, restaurer.
- Un volume Caddy créé par une autre image (propriétaire root) fait échouer l'émission du certificat local (« permission denied » sur `/data/caddy`) : supprimer les volumes `*-caddy-data` et `*-caddy-config`.
- Dev : `MAILER_DSN` pointe sur Mailpit ; vérifier là qu'un e-mail arrive.
