# Headless : l'accueil est servi par Vite (service node, port 5173), pas par Caddy qui ne route que /api.
export BASE_URL ?= http://localhost:5173

.PHONY: https-mobile up down build logs restart shell-php shell-node console test test-only avant-integration stan lint qualite ci check test-ui test-ui-cible controle-leger avant-merge merger avant-pr hooks sauvegarde sauvegarde-jeux

# Les commandes passent par la clé de service (php, node, worker, database), jamais par le nom de conteneur.
up:
	@# Compose ne lit que le .env racine : les secrets YouTube (F16) viennent du .env.local, exportés pour le seul worker.
	@set -a; [ ! -f .env.local ] || eval "$$(grep -E '^(YOUTUBE_API_KEY|LUDOCHRONO_PLAYLIST_ID)=' .env.local)"; set +a; \
	docker compose --profile frontend up -d --wait

# F26 : serveur de développement en HTTPS sur le réseau local, pour la caméra d'un téléphone (README.docker.md).
# « make up » revient en HTTP.
https-mobile:
	@test -n "$(IP)" || { echo "Usage : make https-mobile IP=192.168.1.20"; exit 2; }
	docker compose --profile frontend run --rm --no-deps -T -v ./docker/certs-lan:/certs-ecriture node sh /certs-ecriture/generer.sh $(IP)
	VITE_HTTPS=1 docker compose --profile frontend up -d --force-recreate --wait node
	@echo "Certificat à installer sur le téléphone : docker/certs-lan/ca.crt — puis https://$(IP):5173"

down:
	docker compose --profile frontend down

build:
	docker compose --profile frontend up -d --build --wait

logs:
	docker compose logs -f

restart:
	docker compose --profile frontend restart

shell-php:
	docker compose exec php bash

shell-node:
	docker compose --profile frontend exec node bash

# Raccourcis Symfony : make console cmd="app:bgg:sync-new"
console:
	docker compose exec php php bin/console $(cmd)

# Qualité
test:
	docker compose exec -e APP_ENV=test php vendor/bin/phpunit
	docker compose --profile frontend exec -T node npm test

stan:
	docker compose exec -T php vendor/bin/phpstan analyse --no-progress

lint:
	docker compose --profile frontend exec -T node npm run lint

qualite: stan test lint

# Un test ou un dossier pendant le développement : make test-only T=tests/Functional/AuthTest.php   ou   F=nomDuTest
test-only:
	docker compose exec -e APP_ENV=test php vendor/bin/phpunit $(if $(T),$(T),) $(if $(F),--filter $(F),)

# Les portes de la CI rejouées en environnement vierge (variables minimales, base jetable).
ci:
	outils/ci-local.sh

# Tout ce que la CI vérifie : portes PHP en environnement vierge, puis le front (audit, lint, tests, build).
check: ci
	docker compose --profile frontend exec -T node sh -c 'npm audit --omit=dev --audit-level=high && npm run lint && npm test && npm run build'

# Parcours d'interface (Playwright, image officielle, aucun Node sur le poste) : le stack doit tourner.
test-ui:
	outils/e2e.sh

# En développement : @smoke + les parcours modifiés depuis la branche de base.
test-ui-cible:
	outils/e2e.sh --cible

# Contrôle léger du push vers develop/main (style, analyse).
controle-leger: lint stan

# Niveaux de contrôle (.claude/rules/tests.md) : branche de travail = ciblé ; fusion dans develop = portes de la CI
# + Playwright ciblé ; fusion dans main = tout ; push = léger, sauté si le contenu vient d'être contrôlé.
avant-integration: check
	E2E_PROJET=tous outils/e2e.sh --cible

avant-merge: check test-ui
	outils/controles.sh marquer complet

# Fusionne BRANCHE=<branche> dans develop/main après contrôle complet, sans pousser.
merger:
	outils/controles.sh merger $(BRANCHE)

# Avant d'ouvrir une PR : contrôle de la CI, puis @smoke.
avant-pr: check
	outils/e2e.sh --smoke

# Active les hooks pre-push et pre-merge-commit (une fois par clone).
hooks:
	git config core.hooksPath .githooks

# Sauvegarde de la base de développement, restaurée dans une base jetable pour prouver qu'elle se relit.
sauvegarde:
	outils/sauvegarde-locale.sh

sauvegarde-jeux:
	outils/sauvegarde-jeux.sh
