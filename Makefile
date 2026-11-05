# Makefile
.PHONY: up down build migrate fresh test lint stan ci

DC = docker compose
EXEC = $(DC) exec app

up:
	$(DC) up -d

down:
	$(DC) down

build:
	$(DC) build --pull

migrate:
	$(EXEC) php artisan migrate --force

fresh:
	$(EXEC) php artisan migrate:fresh --seed

lint:
	$(EXEC) ./vendor/bin/pint --test

lint-fix:
	$(EXEC) ./vendor/bin/pint

stan:
	$(EXEC) ./vendor/bin/phpstan analyse --memory-limit=512M

test:
	$(EXEC) ./vendor/bin/pest --parallel

ci: lint stan test