# procurament.urtg.uz — foydali buyruqlar
DC      = docker compose
DEV     = docker compose -f docker-compose.yml -f docker-compose.dev.yml
PROD    = docker compose -f docker-compose.yml -f docker-compose.prod.yml
UIDGID  = $(shell id -u):$(shell id -g)

.PHONY: help setup key up down build logs ps migrate seed fresh test test-backend test-frontend lint build-frontend \
        dev dev-down artisan shell backup restore prod-build prod-up prod-down prod-ps prod-logs prod-migrate \
        prod-seed prod-create-admin prod-cert prod-backup prod-restore update

help: ## Buyruqlar ro‘yxati
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-18s\033[0m %s\n", $$1, $$2}'

setup: ## Yangi muhit: .env, kalit, build, ishga tushirish, migratsiya + demo seed
	@test -f .env || cp .env.example .env
	@$(MAKE) key
	$(DC) up -d --build
	$(DC) exec backend php artisan migrate --force
	$(DC) exec backend php artisan db:seed --force
	@echo "Tayyor: $$(grep ^APP_URL .env | cut -d= -f2)"

key: ## APP_KEY yaratish (bo‘sh bo‘lsa)
	@if grep -q '^APP_KEY=$$' .env; then \
	  KEY=$$(docker run --rm php:8.4-fpm-alpine php -r 'echo "base64:".base64_encode(random_bytes(32));'); \
	  sed -i "s|^APP_KEY=.*|APP_KEY=$$KEY|" .env; echo "APP_KEY yaratildi"; \
	else echo "APP_KEY mavjud"; fi

up: ## Servislarni ishga tushirish
	$(DC) up -d
down: ## To‘xtatish
	$(DC) down
build: ## Image’larni qayta qurish
	$(DC) build
logs: ## Loglar (s=servis nomi)
	$(DC) logs -f --tail=200 $(s)
ps: ## Servislar holati
	$(DC) ps

migrate: ## Migratsiya
	$(DC) exec backend php artisan migrate --force
seed: ## Demo seed (faqat local)
	$(DC) exec backend php artisan db:seed --force
fresh: ## Bazani tozalab qayta yaratish + demo seed (FAQAT local; production’da Laravel bloklaydi)
	$(DC) exec backend php artisan migrate:fresh --seed --force

dev: ## Development rejimi (live kod + Vite HMR)
	$(DEV) up -d --build
dev-down: ## Development rejimini to‘xtatish
	$(DEV) down
artisan: ## Artisan: make artisan c="route:list"
	$(DEV) run --rm -u $(UIDGID) backend php artisan $(c)
shell: ## Backend konteyner shell
	$(DEV) run --rm -u $(UIDGID) backend sh

test: test-backend test-frontend ## Barcha testlar
test-backend: ## Backend testlar (MySQL test bazasi)
	$(DEV) run --rm -u $(UIDGID) backend vendor/bin/phpunit $(args)
test-frontend: ## Frontend testlar
	cd frontend && npm test
lint: ## Lint (Pint + ESLint + TypeScript)
	$(DEV) run --rm --no-deps -u $(UIDGID) backend vendor/bin/pint --test
	cd frontend && npm run lint && npm run typecheck
build-frontend: ## Frontend production build
	cd frontend && npm run build

backup: ## Zaxira nusxa (MySQL + yuklangan fayllar) → backups/
	./scripts/backup.sh
restore: ## Tiklash: make restore f=backups/db-....sql.gz [files=backups/storage-....tar.gz]
	./scripts/restore.sh $(f) $(files)

# ---------------------------------------------------------------- Production (HTTPS)
prod-build: ## Production image’larni qurish
	$(PROD) build --pull
prod-up: ## Production ishga tushirish (build bilan)
	$(PROD) up -d --build --remove-orphans
prod-down: ## Production to‘xtatish (ma’lumotlar saqlanadi)
	$(PROD) down
prod-ps: ## Production servislar holati
	$(PROD) ps
prod-logs: ## Production loglar (s=servis nomi)
	$(PROD) logs -f --tail=200 $(s)
prod-migrate: ## Production migratsiya
	$(PROD) exec backend php artisan migrate --force
prod-seed: ## Tizim ma’lumotnomalari (rollar, statuslar, bosqichlar). Demo ma’lumot production’da yaratilmaydi
	$(PROD) exec backend php artisan db:seed --force
prod-create-admin: ## Birinchi Super Admin (interaktiv)
	$(PROD) exec backend php artisan app:create-admin
prod-cert: ## Let’s Encrypt sertifikatini olish (DNS serverga yo‘naltirilgan bo‘lishi shart)
	./scripts/init-cert.sh
prod-backup: ## Production zaxira nusxa (cron uchun)
	COMPOSE="$(PROD)" ./scripts/backup.sh
prod-restore: ## Production tiklash: make prod-restore f=... [files=...]
	COMPOSE="$(PROD)" ./scripts/restore.sh $(f) $(files)
update: ## Production yangilash (zaxira + git pull + build + migratsiya)
	./scripts/update.sh
