export DOCKER_UID := $(shell id -u)
export DOCKER_GID := $(shell id -g)

PHP := docker compose run --rm php

.PHONY: help build install lint test e2e up down

help:
	@echo "build    build the php images"
	@echo "install  composer install into ./vendor"
	@echo "lint     php -l on all sources"
	@echo "test     unit tests"
	@echo "e2e      nginx + php-fpm end-to-end tests"
	@echo "up       start the dev stack on http://localhost:8080"
	@echo "down     stop the dev stack"

build:
	docker compose build php php-fpm

install:
	$(PHP) composer install --no-interaction --prefer-dist

lint:
	$(PHP) sh -c 'find src public tests -name "*.php" -print0 | xargs -0 -n1 php -l'

test: install
	$(PHP) vendor/bin/phpunit --testsuite unit

e2e: install
	docker compose up -d --build --wait nginx php-fpm
	$(PHP) vendor/bin/phpunit --testsuite e2e; status=$$?; docker compose down; exit $$status

up: install
	docker compose up -d --build --wait nginx php-fpm

down:
	docker compose down
