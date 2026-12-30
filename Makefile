export DOCKER_UID := $(shell id -u)
export DOCKER_GID := $(shell id -g)

PHP := docker compose run --rm php

VERSION ?= $(shell sed 's/.*": *"\(.*\)".*/\1/' .release-please-manifest.json)~git$(shell git rev-parse --short HEAD)

.PHONY: help build certs install lint test e2e up down deb deb-test

help:
	@echo "build    build the php images"
	@echo "install  composer install into ./vendor"
	@echo "lint     php -l on all sources"
	@echo "test     unit tests"
	@echo "e2e      nginx + php-fpm end-to-end tests"
	@echo "up       start the dev stack on http://localhost:8080"
	@echo "down     stop the dev stack"
	@echo "deb      build dist/*.deb"
	@echo "deb-test install it with apt on 24.04 and 26.04 and drive the gate"

deb:
	rm -rf dist
	docker compose run --rm deb packaging/build-deb.sh "$(VERSION)" dist

deb-test: deb
	DEB_TEST_IMAGE=ubuntu:24.04 docker compose run --rm deb-test
	DEB_TEST_IMAGE=ubuntu:26.04 docker compose run --rm deb-test
	docker compose down

build:
	docker compose build php php-fpm

install:
	$(PHP) composer install --no-interaction --prefer-dist

certs:
	mkdir -p nginx/dev/certs
	$(PHP) sh -c 'openssl req -x509 -newkey rsa:2048 -nodes -days 7 -subj /CN=bitrix.test -keyout nginx/dev/certs/key.pem -out nginx/dev/certs/cert.pem 2>/dev/null && chmod 644 nginx/dev/certs/key.pem'

lint:
	$(PHP) sh -c 'find src public tests -name "*.php" -print0 | xargs -0 -n1 php -l'

test: install
	$(PHP) vendor/bin/phpunit --testsuite unit

e2e: install certs
	docker compose up -d --build --wait nginx php-fpm
	$(PHP) vendor/bin/phpunit --testsuite e2e; status=$$?; docker compose down; exit $$status

up: install certs
	docker compose up -d --build --wait nginx php-fpm

down:
	docker compose down
