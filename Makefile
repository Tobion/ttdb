.DEFAULT_GOAL := help

COMPOSE := docker compose
PHP     := $(COMPOSE) exec php
CONSOLE := $(PHP) bin/console

.PHONY: help up down sh install db fixtures test qa fix screenshots legacy-load test-parallel

help: ## Show available targets
	@grep -hE '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*## "} {printf "  \033[36m%-10s\033[0m %s\n", $$1, $$2}'

up: ## Start the dev stack (http://localhost:8080, Mailpit :8025, Adminer :8081)
	HOST_UID=$$(id -u) HOST_GID=$$(id -g) $(COMPOSE) up -d --build

down: ## Stop the dev stack
	$(COMPOSE) down

sh: ## Open a shell in the PHP container
	$(PHP) bash

install: ## Install Composer dependencies
	$(PHP) composer install

db: ## Create/migrate the dev database
	$(CONSOLE) doctrine:database:create --if-not-exists
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration

fixtures: ## Reset the dev database and load fake development data
	$(CONSOLE) foundry:load-fixtures main --no-interaction

test: ## Run PHPUnit (Foundry resets the test database via migrations)
	$(PHP) vendor/bin/phpunit

test-parallel: ## Run PHPUnit in parallel parts, faster than `test`, e.g. parts=8 (default 6)
	tools/test-parallel.sh $(parts)

qa: ## Run all static checks (same as CI)
	$(PHP) vendor/bin/mago format --check
	$(PHP) vendor/bin/mago lint
	$(PHP) vendor/bin/mago analyze
	$(PHP) vendor/bin/mago twig:fmt --check templates
	$(PHP) vendor/bin/mago twig:lint templates
	$(CONSOLE) lint:container
	$(CONSOLE) lint:yaml config translations
	$(CONSOLE) lint:twig templates
	$(CONSOLE) doctrine:schema:validate --skip-sync

fix: ## Apply safe lint fixes, then auto-format PHP and Twig
	-$(PHP) vendor/bin/mago lint --fix
	$(PHP) vendor/bin/mago format
	$(PHP) vendor/bin/mago twig:fmt templates

screenshots: ## Regenerate the guide screenshots in assets/guide, all or e.g. only=match-dates (dev stack with `make fixtures` running)
	tools/screenshots/urls.sh > tools/screenshots/urls.json
	docker run --rm --network host --user $$(id -u):$$(id -g) -e HOME=/tmp -e LANG=de_CH.UTF-8 -e LANGUAGE=de_CH:de -v $(CURDIR):/work -w /work/tools/screenshots \
		mcr.microsoft.com/playwright:v1.58.0-noble sh -c 'npm install --no-audit --no-fund --silent && node screenshots.mjs $(only)'

legacy-load: ## Load the old apps' SQL exports (reference/previous_data/*.sql) into MariaDB: one database per season (Bern: legacy_be…)
	$(COMPOSE) --profile legacy up -d --wait legacy-database
	@for file in reference/previous_data/*.sql; do \
		season=$$(basename $$file .sql | sed -E 's/^ttsfs([0-9]{4}).*/\1/; s/^bern([0-9]{4}).*/be\1/'); \
		echo "legacy_$$season <- $$file"; \
		$(COMPOSE) exec -T legacy-database mariadb -uroot -plegacy -e "DROP DATABASE IF EXISTS legacy_$$season; CREATE DATABASE legacy_$$season CHARACTER SET utf8mb4"; \
		$(COMPOSE) exec -T legacy-database mariadb -uroot -plegacy legacy_$$season < $$file; \
	done
