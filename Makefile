.DEFAULT_GOAL := help
.PHONY: help install start build preview test

help: ## Affiche cette aide
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk -F ':.*## ' '{printf "  make %-10s %s\n", $$1, $$2}'

vendor/autoload.php: composer.lock
	composer install
	@touch $@

install: ## Installe les dépendances
	composer install

start: vendor/autoload.php ## Démarre le site en développement (http://localhost:8000)
	php -S 127.0.0.1:8000 -t public bin/dev-router.php

build: vendor/autoload.php ## Génère le site statique dans build/
	php bin/console app:build

preview: build ## Génère puis sert le site comme en production (http://localhost:8001)
	php -S 127.0.0.1:8001 -t build bin/serve-build.php

test: vendor/autoload.php ## Lance les tests, l'analyse statique et la génération du site
	vendor/bin/phpunit
	vendor/bin/phpstan
	php bin/console app:build
