SHELL := /bin/bash
.DEFAULT_GOAL := help

help: ## Show available targets
	@printf "Usage: make [target]\n\n"
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-10s\033[0m %s\n", $$1, $$2}'

install: ## Build images and install PHP and frontend dependencies
	@test -f .env || cp .env.example .env
	docker compose build
	docker compose run --rm --no-deps php composer install --no-interaction --prefer-dist
	docker compose run --rm --no-deps frontend npm install

up: ## Start the containers (detached, wait until healthy)
	docker compose up -d --wait

down: ## Stop and remove the containers
	docker compose down

shell: ## Open a shell inside the PHP container
	docker compose exec php bash

lint: ## Run PHP-CS-Fixer (dry-run)
	docker compose exec php php vendor/bin/php-cs-fixer fix --dry-run --diff

stan: ## Run PHPStan static analysis
	docker compose exec php php vendor/bin/phpstan analyse --no-progress

deptrac: ## Run Deptrac architecture checks
	docker compose exec php php vendor/bin/deptrac analyse --no-progress --fail-on-uncovered

test: ## Run the test suite
	docker compose exec php php bin/console doctrine:database:create --env=test --if-not-exists
	docker compose exec php php bin/console doctrine:migrations:migrate --env=test --no-interaction
	docker compose exec php php bin/phpunit

migrate: ## Run pending database migrations
	docker compose exec php php bin/console doctrine:migrations:migrate --allow-no-migration --no-interaction

demo-data: ## Seed a small realistic demo dataset (30 customers, 15 products, 200 purchases over 90 days)
	docker compose exec -T php php bin/console app:seed-performance --no-debug --customers=30 --products=15 --purchases=200 --days=90

woo-setup: ## Provision WordPress + WooCommerce locally (idempotent)
	@bash bin/woo_setup.sh

woo-flush: ## Force-run the WooCommerce webhook queue now (optional shortcut)
	docker compose run --rm wp-cli wp action-scheduler run

frontend-lint: ## Lint the React frontend (ESLint + TypeScript)
	docker compose run --rm --no-deps frontend sh -c "test -d node_modules || npm install"
	docker compose run --rm --no-deps frontend npm run lint
	docker compose run --rm --no-deps frontend npm run build


qa: lint stan deptrac test frontend-lint ## Run all quality checks

.PHONY: help install up down shell lint stan deptrac test migrate demo-data woo-setup woo-flush frontend-lint qa
