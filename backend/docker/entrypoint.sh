#!/bin/sh
set -e

# Root sifatida ishga tushganda: storage huquqlarini tuzatib, buyruqlarni www-data nomidan bajaramiz.
as_app() {
  if [ "$(id -u)" = "0" ]; then su-exec www-data "$@"; else "$@"; fi
}

if [ "$(id -u)" = "0" ]; then
  mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions \
           storage/framework/views storage/logs bootstrap/cache
  chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true
fi

# Production xavfsizlik tekshiruvi: xavfli sozlama bilan ilova umuman ishga tushmaydi.
if [ "${APP_ENV:-local}" = "production" ]; then
  fail() { echo "XATO (production): $1" >&2; exit 1; }
  [ -n "${APP_KEY:-}" ] || fail "APP_KEY bo‘sh — 'make key' bajaring."
  case "${APP_DEBUG:-false}" in true|1|TRUE|True) fail "APP_DEBUG=true production’da taqiqlangan." ;; esac
  [ "${DB_USERNAME:-}" != "root" ] || fail "DB_USERNAME=root taqiqlangan — alohida DB foydalanuvchisi bering."
  case "${DB_PASSWORD:-}" in ''|root|secret|password|procurament|*'<'*) fail "DB_PASSWORD bo‘sh, standart yoki namunadagi qiymat." ;; esac
  [ "${#DB_PASSWORD}" -ge 12 ] || fail "DB_PASSWORD kamida 12 belgidan iborat bo‘lsin."
  case "${APP_URL:-}" in https://*) ;; *) echo "OGOHLANTIRISH: APP_URL https:// bilan boshlanmaydi (${APP_URL:-bo‘sh})." >&2 ;; esac
fi

if [ "${APP_ENV:-local}" = "production" ]; then
  as_app php artisan config:cache >/dev/null
  as_app php artisan route:cache >/dev/null
  as_app php artisan event:cache >/dev/null
fi

# Faqat asosiy backend konteynerida (RUN_MIGRATIONS=true)
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  as_app php artisan migrate --force --no-interaction
fi

# php-fpm master root bo‘lib qoladi (worker’lar www-data), boshqa buyruqlar — www-data
if [ "$1" = "php-fpm" ] || [ "$(id -u)" != "0" ]; then
  exec "$@"
fi
exec su-exec www-data "$@"
