#!/usr/bin/env bash
# Production yangilash: zaxira → kod (git pull) → build → qayta ishga tushirish (migratsiya backend start’ida).
source "$(dirname "$0")/lib.sh"
export COMPOSE="${COMPOSE:-docker compose -f docker-compose.yml -f docker-compose.prod.yml}"
read -r -a COMPOSE_CMD <<< "$COMPOSE"

log "1/5 Zaxira nusxa"
if [ -n "$(dc ps --status running -q mysql 2>/dev/null)" ]; then
  "$ROOT_DIR/scripts/backup.sh"
else
  log "MySQL ishlamayapti — zaxira o‘tkazib yuborildi (birinchi o‘rnatish?)"
fi

log "2/5 Kod yangilanmoqda"
if [ -d .git ]; then
  git pull --ff-only
else
  log ".git topilmadi — kod qo‘lda yangilangan deb hisoblanadi"
fi

log "3/5 Image’lar qurilmoqda"
dc build --pull

log "4/5 Servislar qayta ishga tushirilmoqda (backend migratsiyani o‘zi bajaradi)"
dc up -d --remove-orphans

log "5/5 Holat tekshirilmoqda"
for _ in $(seq 1 30); do
  status="$(docker inspect -f '{{.State.Health.Status}}' "$(dc ps -q backend)" 2>/dev/null || echo unknown)"
  [ "$status" = "healthy" ] && break
  sleep 5
done
[ "${status:-}" = "healthy" ] || die "backend sog‘lom holatga o‘tmadi: $(dc ps backend)"
dc exec -T backend php artisan migrate:status --no-interaction | tail -n 3
dc ps
log "Yangilash yakunlandi"
