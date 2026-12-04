.DEFAULT_GOAL := help

COMPOSE := docker compose
PHP     := $(COMPOSE) exec php
CONSOLE := $(PHP) bin/console

.PHONY: help up down sh install db db-test test qa fix

help: ## Show available targets
	@grep -hE '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*## "} {printf "  \033[36m%-10s\033[0m %s\n", $$1, $$2}'

up: ## Start the dev stack (http://localhost:8080, Mailpit http://localhost:8025)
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

db-test: ## Create/migrate the test database
	$(CONSOLE) doctrine:database:create --if-not-exists --env=test
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration --env=test

test: db-test ## Run PHPUnit
	$(PHP) vendor/bin/phpunit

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

fix: ## Auto-format PHP and Twig, apply safe lint fixes
	$(PHP) vendor/bin/mago format
	$(PHP) vendor/bin/mago twig:fmt templates
	$(PHP) vendor/bin/mago lint --fix
