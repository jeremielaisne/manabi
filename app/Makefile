# ==========================================
# MANABI - Makefile
# ==========================================

.PHONY: help build up down restart install install-sql terminal logs ps require-php \
        composer console cache-clear migrate migration fixtures test lint \
        phpstan cs-check cs-fix quality

# Resolve the repository from this Makefile so Compose always loads the root
# SQLite configuration, even when Make is invoked from app/ or another folder.
MAKEFILE_DIR := $(dir $(abspath $(lastword $(MAKEFILE_LIST))))
REPOSITORY_ROOT := $(abspath $(MAKEFILE_DIR)/..)
COMPOSE := docker compose -f "$(REPOSITORY_ROOT)/compose.yaml"
PHP := $(COMPOSE) exec -T php
PHP_TTY := $(COMPOSE) exec php

# Commande par défaut
help:
	@echo ""
	@echo " MANABI - Commandes disponibles (depuis la racine du dépôt)"
	@echo " --------------------------------"
	@echo " make build          Construire les images Docker"
	@echo " make up             Démarrer les conteneurs"
	@echo " make down           Arrêter les conteneurs de la configuration racine"
	@echo " make restart        (Re)démarrer les conteneurs"
	@echo " make install        Construire, démarrer et installer les dépendances"
	@echo " make install-sql    Créer la base si nécessaire et appliquer les migrations"
	@echo " make terminal       Ouvrir un terminal dans PHP"
	@echo " make logs           Afficher les logs Docker"
	@echo " make ps             État des conteneurs"
	@echo ""
	@echo " Symfony / Doctrine"
	@echo " make console        Afficher l'aide de la console Symfony"
	@echo " make cache-clear    Vider le cache Symfony"
	@echo " make migrate        Exécuter les migrations"
	@echo " make migration      Générer une migration"
	@echo " make fixtures       Charger les fixtures (purge les données existantes)"
	@echo " make test           Lancer les tests"
	@echo " make lint           Vérifier le conteneur Symfony et les templates Twig"
	@echo " make phpstan        Analyser les types et le code PHP"
	@echo " make cs-check       Vérifier le style sans modifier les fichiers"
	@echo " make cs-fix         Appliquer le style Symfony aux fichiers PHP"
	@echo " make quality        Lancer PHPStan et la vérification de style"
	@echo ""
	@echo " Composer"
	@echo ' make composer COMPOSER_ARGS="validate"'
	@echo ""

# ==========================================
# Docker
# ==========================================

build:
	$(COMPOSE) build

up:
	$(COMPOSE) up -d

down:
	$(COMPOSE) down

restart: up
	$(COMPOSE) restart

logs:
	$(COMPOSE) logs -f

ps:
	$(COMPOSE) ps

require-php:
	@$(COMPOSE) ps --status running --services | grep -qx php || { echo "Le service PHP n'est pas démarré. Lancez 'make up' depuis la racine du dépôt." >&2; exit 1; }

terminal: require-php
	$(PHP_TTY) sh

# ==========================================
# Installation
# ==========================================

install: build up
	$(PHP) composer install
	@echo "Installation terminée."

install-sql: require-php
	$(PHP) php bin/console doctrine:database:create --if-not-exists
	$(PHP) php bin/console doctrine:migrations:migrate --no-interaction

# ==========================================
# Symfony
# ==========================================

console: require-php
	$(PHP) php bin/console $(ARGS)

cache-clear: require-php
	$(PHP) php bin/console cache:clear

migrate: require-php
	$(PHP) php bin/console doctrine:migrations:migrate --no-interaction

migration: require-php
	$(PHP) php bin/console make:migration

fixtures: require-php
	$(PHP) php bin/console doctrine:fixtures:load

# ==========================================
# Composer
# ==========================================

composer: require-php
	@if [ -z "$(strip $(COMPOSER_ARGS))" ]; then echo 'Usage: make composer COMPOSER_ARGS="validate"' >&2; exit 2; fi
	$(PHP) composer $(COMPOSER_ARGS)

# ==========================================
# Qualité / Tests
# ==========================================

test: require-php
	$(PHP) php bin/phpunit

lint: require-php
	$(PHP) php bin/console lint:container
	$(PHP) php bin/console lint:twig templates

phpstan: require-php
	$(PHP) php vendor/bin/phpstan analyse --configuration=phpstan.neon.dist --no-progress --memory-limit=512M

cs-check: require-php
	$(PHP) php vendor/bin/php-cs-fixer fix --dry-run --diff --config=.php-cs-fixer.dist.php

cs-fix: require-php
	$(PHP) php vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.dist.php

quality: phpstan cs-check
