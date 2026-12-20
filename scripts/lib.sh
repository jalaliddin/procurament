#!/usr/bin/env bash
# Skriptlar uchun umumiy yordamchilar (source qilinadi).
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

# COMPOSE muhit o‘zgaruvchisi bilan almashtirish mumkin; production: make prod-* buyruqlari uni o‘zi beradi.
read -r -a COMPOSE_CMD <<< "${COMPOSE:-docker compose}"
dc() { "${COMPOSE_CMD[@]}" "$@"; }

log() { printf '[%s] %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*"; }
die() { printf 'XATO: %s\n' "$*" >&2; exit 1; }

# .env dan bitta qiymatni o‘qish (source qilinmaydi: parollardagi $ va boshqa belgilar xavfsiz qoladi)
env_get() {
  [ -f .env ] || return 0
  grep -E "^$1=" .env | tail -n 1 | cut -d= -f2- | sed -e 's/^"\(.*\)"$/\1/' -e "s/^'\(.*\)'$/\1/"
}

require_running() {
  local service
  for service in "$@"; do
    [ -n "$(dc ps --status running -q "$service" 2>/dev/null)" ] || die "'$service' servisi ishlamayapti (make up / make prod-up)."
  done
}
