# aqoj — socle Docker

Genere par `.claude/scripts/setup-symfony.sh` le 2026-10-09. Symfony sur
FrankenPHP (Caddy integre, mode worker), PostgreSQL.
Projet **headless** : front React separe (`frontend/`), mode same-origin.

Serveur staging/prod : partage. Traefik en frontal (reseau externe `proxy`), TLS gere par Traefik, TRUSTED_PROXIES a declarer cote Symfony pour le reseau du proxy..

## Inventaire

| Fichier | Role |
|---|---|
| `.env` | Variables Docker Compose : versions, ports, UID/GID, `POSTGRES_*` |
| `.env.staging.local.dist` / `.env.prod.local.dist` | Modeles de secrets, committes |
| `.env.staging.local` / `.env.prod.local` | Secrets reels — jamais committes |
| `compose.yml` | Socle : services `php`, `worker`, `database`, `libretranslate`, `node` (profil `frontend` : `docker compose --profile frontend up -d`, une fois le front installe) |
| `compose.dev.yml` | Ajoute `mailpit`, qui retient les emails de developpement |
| `compose.dev.yml` / `compose.staging.yml` / `compose.prod.yml` | Overrides par environnement |
| `docker/php/**` | Dockerfile, Caddyfile(s), scripts d'entrypoint/healthcheck/installation |
| `outils/**` | Outillage d'exploitation, versionne car `.claude/` n'arrive pas sur le serveur |
| `docker/node/Dockerfile` | Serveur de developpement du front |
| `app/` | Code applicatif Symfony (installe apres coup) |
| `frontend/` | Code applicatif React (installe apres coup) |

## Demarrage

```sh
docker compose up -d --wait
docker compose exec php install-symfony
```

## Ports

| Variable | Valeur par defaut | Publie par |
|---|---|---|
| `HTTP_PORT` | 80 | dev |
| `HTTPS_PORT` | 443 | dev |
| `HTTP3_PORT` | 443/udp | aucun environnement : HTTP/3 est désactivé en dev (conventions §24), et Traefik termine le TLS ailleurs |
| `POSTGRES_PORT` | 5432 | dev uniquement, sur `127.0.0.1` |
| `MAILPIT_PORT` | 8025 | dev uniquement, sur `127.0.0.1` — interface web de l'attrapeur d'emails ; son port SMTP (1025) reste interne |
| `NODE_PORT` | 5173 | dev uniquement |

Pour faire tourner ce projet en parallele d'un autre, decaler
`HTTP_PORT`/`HTTPS_PORT`/`HTTP3_PORT` dans le `.env` — jamais en
inspectant l'hote (conventions, section 4).

## Essayer la caméra sur un téléphone (HTTPS local)

Un navigateur n'ouvre la caméra que sur `localhost` ou en HTTPS. Pour essayer « Scanner une boîte » (`/scanner`)
depuis un téléphone du même réseau Wi-Fi, le serveur de développement du front passe en HTTPS, à la demande :

1. Relever l'adresse du poste : `ipconfig getifaddr en0` (macOS).
2. `make https-mobile IP=192.168.1.20` : génère dans `docker/certs-lan/` (ignoré par git, hors du build des images) un
   certificat de 30 jours pour cette adresse et une autorité dont la clé est aussitôt supprimée, puis relance `node`
   en HTTPS. Rien n'est installé sur le poste.
3. Envoyer `docker/certs-lan/ca.crt` au téléphone (AirDrop, e-mail à soi-même) et l'approuver :
   - iPhone : ouvrir le fichier, installer le profil (Réglages > Général > VPN et gestion de l'appareil), puis activer
     la confiance dans Réglages > Général > Informations > Réglages des certificats de confiance ;
   - Android : Réglages > Sécurité > Chiffrement et identifiants > Installer un certificat > Certificat CA (l'intitulé
     varie selon le fabricant).
4. Ouvrir `https://192.168.1.20:5173/scanner` sur le téléphone (accepter l'alerte du pare-feu macOS s'il y en a une).
5. Ensuite : `make up` revient en HTTP ; retirer le certificat du téléphone et supprimer
   `docker/certs-lan/ca.crt`, `dev.crt` et `dev.key`.

Le serveur de développement (inscription libre) est alors joignable par tout le réseau local : le faire sur un réseau
de confiance. L'approbation du certificat par Safari sur iPhone pour ouvrir la caméra **reste à vérifier**.

Vite ne pose aucun en-tête : la CSP et la `Permissions-Policy` se vérifient sur le build servi par Caddy
(image `prod`, ou `frontend/dist` copié dans `/srv/frontend` du conteneur `php`).

## Environnements

Deux environnements deployes, chacun sur sa branche et dans son propre clone.
Le suffixe d'environnement des noms de conteneurs, du reseau et des volumes
(conventions, section 2) leur permet de cohabiter sur un meme hote.

| Branche | Environnement | Clone conseille |
|---|---|---|
| `develop` | pre-production (PPD) | `<racine>/aqoj-ppd` |
| `main` | production | `<racine>/aqoj` |

`<racine>` est l'endroit ou vous rangez vos projets — `/srv`, `/docker`,
`/home/<utilisateur>`, peu importe. Les scripts d'outillage deduisent le
chemin reel de leur propre emplacement : rien n'est code en dur.

On travaille sur des branches `feat/*` ou `fix/*`, fusionnees dans
`develop` pour valider en PPD, puis dans `main` pour livrer. Un
deploiement est donc toujours un `git pull`, jamais une copie de fichiers.

### Prealable : acces du serveur au depot

Si le depot est prive, un `git clone` depuis le serveur echoue tant qu'aucune
cle n'y est autorisee. Utiliser une **cle de deploiement en lecture seule**,
propre a ce depot — pas la cle personnelle d'un poste de travail, qui donnerait
au serveur l'acces a tous vos depots.

```sh
ssh-keygen -t ed25519 -C "aqoj-vps" -f ~/.ssh/aqoj_deploy -N ""
cat ~/.ssh/aqoj_deploy.pub
```

Coller la cle dans GitHub → depot → **Settings** → **Deploy keys**, en laissant
« Allow write access » **decoche**. Puis, sur le serveur :

```sh
cat >> ~/.ssh/config <<'FIN'

Host github-aqoj
    HostName github.com
    User git
    IdentityFile ~/.ssh/aqoj_deploy
    IdentitiesOnly yes
FIN
chmod 600 ~/.ssh/config
ssh -T git@github-aqoj
```

L'alias evite d'imposer cette cle a tout `github.com`, et l'URL distante le
retient : les `git pull` de redeploiement fonctionnent sans reconfiguration.

### Prealable : Traefik

Relever la configuration du Traefik en place plutot que la supposer — nom du
reseau, entrypoint HTTPS, certresolver. Ces trois valeurs sont a reporter dans
`compose.staging.yml` et `compose.prod.yml` si elles different des valeurs
par defaut. Le DNS du domaine doit pointer sur le serveur **avant** le premier
demarrage, sans quoi Let's Encrypt ne peut pas emettre le certificat.

### Pre-production (PPD)

```sh
git clone -b develop git@github.com:<compte>/aqoj.git <racine>/aqoj-ppd
cd <racine>/aqoj-ppd
cp .env.staging.local.dist .env.staging.local   # une fois, puis renseigner
docker compose -f compose.yml -f compose.staging.yml --env-file .env.staging.local up -d --build --wait
```

### Production

```sh
git clone -b main git@github.com:<compte>/aqoj.git <racine>/aqoj
cd <racine>/aqoj
cp .env.prod.local.dist .env.prod.local         # une fois, puis renseigner
docker compose -f compose.yml -f compose.prod.yml --env-file .env.prod.local up -d --build --wait
```

`RUN_MIGRATIONS=0` en production : mise a jour de schema jouee
explicitement au deploiement, jamais au demarrage du conteneur.

### Liste de mise en service

Ordre à suivre pour un environnement neuf (préproduction d'abord, production ensuite). Cases à cocher, une par étape ;
les détails sont dans les sections voisines et dans `GITHUB.md`.

1. **Serveur** : Docker, réseau `traefik` en place, DNS du domaine pointé sur le serveur (`outils/diagnostic-traefik.sh` relève la configuration réelle de Traefik).
2. **Clone** de la bonne branche (`develop` en PPD, `main` en production) avec une clé de déploiement en lecture seule.
3. **Secrets** : `cp .env.<env>.local.dist .env.<env>.local`, puis `sh outils/renseigner-secrets.sh <env>`. Obligatoires, sans quoi `docker compose build` refuse de démarrer ou le site refuse d'agir :
   - `APP_SECRET`, `JWT_SECRET`, `POSTGRES_PASSWORD`, `BGG_TOKEN`, `SERVER_NAME`, `PUBLIC_URL` (`https://<domaine>`, sans barre finale), `MAILER_DSN` et `MAILER_FROM`, `ALERT_EMAIL` ;
   - **`ALTCHA_HMAC_SECRET`** (`openssl rand -hex 32`, un par environnement) : **vide en production, connexion, inscription et mot de passe oublié sont tous refusés** (échec fermé) ;
   - `REGISTRATION_MODE=adhesion`, `EDJ_URL` et `AQOJ_PARTAGE_SECRET` (même valeur que côté edj) ; sans eux, la vérification d'adhésion répond « momentanément impossible » ;
   - `YOUTUBE_API_KEY` et `LUDOCHRONO_PLAYLIST_ID` (facultatifs : vides, `app:videos:sync` s'arrête sans appel) ;
   - en préproduction, des horaires `BGG_*_CRON` décalés de la production : les deux partagent le jeton BGG.
4. **Pages légales** : relire `frontend/src/legal.js` (identité, hébergeur, contact), car les `VITE_*` n'atteignent pas l'image de production (`README.md`, « Production »).
5. **Premier déploiement** : `docker compose -f compose.yml -f compose.<env>.yml --env-file .env.<env>.local up -d --build --wait`, puis `docker compose … exec php php bin/console doctrine:migrations:migrate -n` (`RUN_MIGRATIONS=0`). Le premier démarrage de `libretranslate` est lent (modèles à télécharger, jusqu'à 5 minutes).
6. **Vérifier de l'extérieur** : `curl -sI https://<domaine>/` ; l'image porte la CSP (`'wasm-unsafe-eval'`) et la `Permissions-Policy` qui ouvre la caméra pour le scan, et le scan exige HTTPS.
7. **Comptes et catalogue** : `app:user:admin <e-mail>` pour le premier administrateur, `app:invitation:create` pour les invitations ; catalogue par `app:import:catalogue` ou restauration d'une sauvegarde (`outils/sauvegarde-jeux.sh`, restauration en en-tête).
8. **Planificateur** : `docker compose … logs worker` et `exec php php bin/console debug:scheduler` ; un redéploiement qui reconstruit l'image recrée le `worker`, sinon `docker compose … restart worker`.
9. **Sauvegarde** planifiée et **restauration testée** (section « Sauvegardes »).
10. **Déploiement continu** : `outils/installer-deploiement.sh`, secrets GitHub, puis variable `DEPLOIEMENT_STAGING` ou `DEPLOIEMENT_PROD` à `oui` en dernier (`GITHUB.md`).
11. **Mails** : un e-mail de test (inscription ou mot de passe oublié) arrive bien, et l'alerte `ALERT_EMAIL` aussi.

Avant la première mise en production, `develop` doit être intégré dans `main` (`make merger`) et le contrôle complet passé.

### Deploiement continu depuis GitHub

Une fois le clone en place, poser les acces du deploiement automatique (cle
Actions, forced command, empreinte du serveur) :

```sh
sh outils/installer-deploiement.sh utilisateur [nom]    # par root, une fois par serveur (defaut : deploy)
sh outils/installer-deploiement.sh serveur              # une fois par serveur
sh outils/installer-deploiement.sh projet prod          # depuis la racine du clone de prod
sh outils/installer-deploiement.sh projet staging       # depuis la racine du clone de PPD
```

A lancer sous un utilisateur de deploiement dedie, pas sous root
(`sudo sh outils/installer-deploiement.sh utilisateur` le cree). L'URL du
depot clone est en `git@github.com:`, de preference, pas en alias d'hote.

Le script affiche ce qu'il faut coller dans GitHub, **Settings → Secrets and
variables → Actions** :

| | Production | Pre-production |
|---|---|---|
| Secrets | `DEPLOIEMENT_HOTE`, `DEPLOIEMENT_UTILISATEUR`, `DEPLOIEMENT_CLE_PRIVEE`, `DEPLOIEMENT_KNOWN_HOSTS` | les memes, prefixes de `STAGING_` |
| Variable | `DEPLOIEMENT_PROD = oui` | `DEPLOIEMENT_STAGING = oui` |

**La variable est l'interrupteur.** Absente ou differente de `oui`, le job de
deploiement est ignore : le depot construit et verifie, il ne livre rien, et
suspendre un deploiement ne demande pas de toucher aux secrets. Les deux jeux de
secrets ne sont pas interchangeables — chaque cle est figee sur son
environnement par sa forced command.

**La liste complete de ce qui se configure dans GitHub — et dans quel ordre —
est dans `GITHUB.md`**, a la racine du projet : branches, acces du serveur au
depot, secrets, reglages Actions, protection des branches, Dependabot, et un
recapitulatif en cases a cocher.

### Renseigner les secrets — a faire AVANT le premier build

Les variables obligatoires sont declarees `${VAR:?}` : `docker compose
build` lui-meme refuse de demarrer tant que l'une d'elles est vide. Elles se
produisent donc avec des outils qui ne doivent rien a ce projet — une commande
passant par l'image du projet serait circulaire, l'image ne pouvant pas se
construire sans ces valeurs.

```sh
sh outils/renseigner-secrets.sh prod            # ou staging
```

Le script lit les valeurs que le modele laisse vides et deduit de leur nom
comment les produire : un `*_SECRET` est tire au hasard, un
`*_PASSWORD_HASH` demande un mot de passe en saisie masquee et le hache, le
reste est demande. Il restreint ensuite les droits du fichier et verifie que
`docker compose` accepte la configuration.

A la main, si vous preferez :

```sh
openssl rand -hex 32                            # secret applicatif

read -rs -p "Mot de passe : " MDP && echo       # jamais en argument : historique du shell
docker run --rm -e MDP php:8.4-cli 	    php -r 'echo password_hash(getenv("MDP"), PASSWORD_BCRYPT, ["cost" => 13]), PHP_EOL;'
unset MDP
```

Coller tout hachage **entre guillemets simples** : il contient des `$`.

### Verifier — depuis l'exterieur

Derriere un proxy, un conteneur peut etre `healthy` et le site inaccessible :
la sonde interne ne traverse pas Traefik. Le controle qui compte :

```sh
curl -sI https://<domaine>/ | head -3
```

Une **boucle de redirection** signifie que le conteneur fait son propre HTTPS :
verifier que l'override injecte `SERVER_NAME: ":80"`. Un **502** signifie que
Traefik joint le mauvais reseau : verifier l'etiquette
`traefik.docker.network`.

### Redeployer

```sh
git pull
docker compose -f compose.yml -f compose.<env>.yml --env-file .env.<env>.local up -d --build --wait
```

### Si vous deplacez ou renommez le clone

La forced command de `authorized_keys` porte le chemin **absolu** du script
de deploiement. Un clone deplace la laisse pointer dans le vide, et le
workflow echoue sur `No such file or directory`, code 127 — l'authentification
SSH ayant parfaitement fonctionne, seule la cible est fausse.

Relancer depuis le nouvel emplacement suffit, la cle est inchangee et les
secrets GitHub restent valables :

```sh
sh outils/installer-deploiement.sh projet prod
```

Les volumes survivent au rebuild. **Ne jamais passer `--volumes`** a
`docker compose down` sur un environnement portant des donnees.

### Traduction des descriptions (`libretranslate`)

BGG n'a qu'une description par jeu, en anglais. Le service `libretranslate` (LibreTranslate, moteur Argos Translate,
CPU seulement, paire `en,fr`) la traduit sur place : **aucun texte ne quitte l'hote**. Il n'est pas dans le manifeste
d'agence (ecart signale) : il s'ajoute aux services `php`, `worker`, `database`.

- Reseau du projet uniquement, **aucun port publie**. `php` et `worker` le joignent par `LIBRETRANSLATE_URL`
  (`http://libretranslate:5000`, en dur dans `compose.yml`). Sans cette variable, la traduction est desactivee et les
  descriptions restent en anglais : aucune page ne casse.
- Version : `LIBRETRANSLATE_VERSION` (`.env` et les deux `.dist`), tag verifie sur Docker Hub.
- **Premier demarrage lent** : les modeles se telechargent (quelques centaines de Mo) dans le volume
  `aqoj-<env>-libretranslate-models`, d'ou un `start_period` de 5 minutes. Les volumes survivent au rebuild : ne pas
  les supprimer, sous peine de retelecharger. Compter 2 a 4 Go de memoire libre sur l'hote (estimation des guides
  de l'editeur, a mesurer sur le serveur).
- Staging et production : `cap_drop: ALL` (verifie : le service demarre et passe son controle de sante sans aucune capability).
- Rien n'en depend : si le service est arrete, `docker compose up -d --wait` ne bloque pas les autres, et les
  descriptions manquantes sont reprises plus tard par le worker.
- Controle : `docker compose exec php php bin/console app:translate:descriptions --dry-run` compte ce qui attend ;
  `docker compose logs -f libretranslate` pour le service.
- Premier `up` apres cette mise a jour : `docker compose up -d --build --wait` recree aussi `php` et `worker` pour qu'ils recoivent
  `LIBRETRANSLATE_URL` et `TRANSLATE_CRON`. **Ne pas le lancer pendant un enrichissement BGG en cours** (il le tue ; la reprise est sans perte).

### Sauvegardes

La base PostgreSQL porte tout ce qui n'est pas rejouable : comptes, ludothèques, notes, envies, parties. Le catalogue BGG se
reconstruit par les tâches planifiées, mais lentement ; le sauvegarder évite des jours d'enrichissement. Les images viennent du CDN
de BGG : rien à sauvegarder de ce côté.

```sh
sh outils/sauvegarder.sh prod                       # pg_dump -Fc dans sauvegardes/, vérifié, puis copié par rsync
sh outils/tester-restauration.sh sauvegardes/<fichier>.dump   # restaure dans une base jetable et contrôle
```

- **`BACKUP_REMOTE` est obligatoire** en préproduction et en production (destination rsync hors du serveur, chiffrée au repos) ;
  `BACKUP_KEEP_DAYS` règle la rétention locale (14 jours). À poser dans la crontab du serveur, jamais dans un fichier committé.
  Le script ne se planifie pas seul : ajouter la ligne de `crontab` (une fois par nuit, après la fenêtre BGG de 1 h à 4 h).
- La sauvegarde contient des données personnelles (RGPD, art. 32) : dossier en 700, fichiers en 600.
- **Restaurer** une fois avant la mise en service, puis après chaque changement de version de PostgreSQL : une sauvegarde jamais relue n'est qu'une hypothèse.
- Le volume `aqoj-<env>-libretranslate-models` n'a rien à sauvegarder : les modèles se retéléchargent.
- En développement : `make sauvegarde` (base entière) et `make sauvegarde-jeux` (catalogue seul).
- Un changement de version majeure de PostgreSQL ne relit pas l'ancien volume : `pg_dump -Fc`, recréer le volume, restaurer.

### Rotation des journaux

`compose.yml` plafonne les journaux Docker de `php` (accès Caddy, adresses IP comprises), `worker`, `database` et `libretranslate` : 3 fichiers de 10 Mo au plus par service (`x-journaux`). Ils sont supprimés avec le conteneur, à chaque redeploiement. La politique de confidentialite le dit : toute modification de ces valeurs s'y reporte.

### Observabilite

Metriques Caddy — la source pour tout ce qui est HTTP : trafic, codes, histogrammes de
latence. Port interne 2020, jamais publie — joignable depuis le reseau du projet uniquement, et
seulement une fois l'application installee :

```sh
docker run --rm --network aqoj curlimages/curl:latest \
  -s http://aqoj-php:2020/metrics
```
