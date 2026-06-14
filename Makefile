.PHONY: up down install db-setup db-reset test lint cs-fix phpstan build clean shell-api shell-db shell-web

# ── Docker Environment ──────────────────────────────────────────────

up:
	docker compose up -d

down:
	docker compose down

restart: down up

logs:
	docker compose logs -f

# ── Dependencies ─────────────────────────────────────────────────────

install:
	@echo "Instalando dependencias PHP..."
	cd apps/api && composer install
	@echo "Instalando dependencias Node..."
	npm ci

# ── Database ─────────────────────────────────────────────────────────

db-setup:
	@echo "Creando base de datos..."
	php apps/api/bin/console doctrine:database:create --if-not-exists
	@echo "Aplicando migraciones..."
	php apps/api/bin/console doctrine:migrations:migrate --no-interaction
	@echo "Cargando datos de ejemplo..."
	php apps/api/bin/console doctrine:fixtures:load --no-interaction

db-reset:
	@echo "Eliminando base de datos..."
	php apps/api/bin/console doctrine:database:drop --force --if-exists
	@echo "Recreando..."
	php apps/api/bin/console doctrine:database:create
	@echo "Migrando..."
	php apps/api/bin/console doctrine:migrations:migrate --no-interaction
	@echo "Cargando fixtures..."
	php apps/api/bin/console doctrine:fixtures:load --no-interaction

db-migrate:
	php apps/api/bin/console doctrine:migrations:migrate --no-interaction

db-diff:
	php apps/api/bin/console doctrine:migrations:diff

db-validate:
	php apps/api/bin/console doctrine:schema:validate

# ── Testing ──────────────────────────────────────────────────────────

test:
	@echo "Ejecutando tests PHP..."
	php apps/api/bin/phpunit
	@echo "Ejecutando tests frontend..."
	npm run test -w apps/web || true

test-api:
	php apps/api/bin/phpunit

test-web:
	npm run test -w apps/web || true

test-coverage:
	php apps/api/bin/phpunit --coverage-html coverage/api --coverage-text

# ── Linting & Static Analysis ────────────────────────────────────────

lint:
	@echo "Lint PHP..."
	cd apps/api && vendor/bin/php-cs-fixer fix --dry-run --diff
	@echo "Lint TypeScript..."
	npm run lint

cs-fix:
	cd apps/api && vendor/bin/php-cs-fixer fix

phpstan:
	cd apps/api && vendor/bin/phpstan analyse --level=8

# ── Build ────────────────────────────────────────────────────────────

build:
	npm run build

# ── Shell Access ─────────────────────────────────────────────────────

shell-api:
	docker compose exec api sh

shell-db:
	docker compose exec postgres psql -U lume -d lume_galicia

shell-web:
	docker compose exec web sh

# ── Cache ────────────────────────────────────────────────────────────

cache-clear:
	php apps/api/bin/console cache:clear

# ── Queue ────────────────────────────────────────────────────────────

queue-consume:
	php apps/api/bin/console messenger:consume scoring_standard scoring_high_priority -vv

# ── Clean ────────────────────────────────────────────────────────────

clean:
	@echo "Limpando artefactos..."
	rm -rf apps/api/var/cache/*
	rm -rf apps/api/var/log/*
	rm -rf apps/web/.next
	rm -rf node_modules
	rm -rf coverage
	rm -rf apps/api/vendor
	@echo "Limpo."

# ── Security ─────────────────────────────────────────────────────────

security-check:
	cd apps/api && composer audit
	npm audit
