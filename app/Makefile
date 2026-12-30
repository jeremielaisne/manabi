```makefile
# ==========================================
# MANABI - Makefile
# ==========================================

.PHONY: help build up down restart install install-sql terminal logs ps \
        composer console cache-clear migrate migration fixtures test lint

# Service PHP Docker
PHP = docker compose exec php

# Commande par défaut
help:
	@echo ""
	@echo " MANABI - Commandes disponibles"
	@echo " --------------------------------"
	@echo " make build          Construire les images Docker"
	@echo " make up             Démarrer les conteneurs"
	@echo " make down           Arrêter les conteneurs"
	@echo " make restart        Redémarrer les conteneurs"
	@echo " make install        Installation complète du projet"
	@echo " make install-sql    Initialiser la base de données"
	@echo " make terminal       Ouvrir un terminal dans PHP"
	@echo " make logs           Afficher les logs Docker"
	@echo " make ps             État des conteneurs"
	@echo ""
	@echo " Symfony / Doctrine"
	@echo " make console        Ouvrir la console Symfony"
	@echo " make cache-clear    Vider le cache Symfony"
	@echo " make migrate        Exécuter les migrations"
	@echo " make migration      Générer une migration"
	@echo " make fixtures       Charger les fixtures (efface les données)"
	@echo " make test           Lancer les tests"
	@echo " make lint           Vérifier la syntaxe PHP"
	@echo ""
	@echo " Composer"
	@echo " make composer       Ouvrir Composer"
	@echo ""

# ==========================================
# Docker
# ==========================================

build:
	docker compose build

up:
	docker compose up -d

down:
	docker compose down

restart:
	docker compose restart

logs:
	docker compose logs -f

ps:
	docker compose ps

terminal:
	$(PHP) sh

# ==========================================
# Installation
# ==========================================

install: build up
	$(PHP) composer install
	@echo "Installation terminée."

install-sql:
	$(PHP) php bin/console doctrine:database:create --if-not-exists
	$(PHP) php bin/console doctrine:migrations:migrate --no-interaction

# ==========================================
# Symfony
# ==========================================

console:
	$(PHP) php bin/console

cache-clear:
	$(PHP) php bin/console cache:clear

migrate:
	$(PHP) php bin/console doctrine:migrations:migrate --no-interaction

migration:
	$(PHP) php bin/console make:migration

fixtures:
	$(PHP) php bin/console doctrine:fixtures:load

# ==========================================
# Composer
# ==========================================

composer:
	$(PHP) composer

# ==========================================
# Qualité / Tests
# ==========================================

test:
	$(PHP) php bin/phpunit

lint:
	$(PHP) php bin/console lint:container
	$(PHP) php bin/console lint:twig templates
```