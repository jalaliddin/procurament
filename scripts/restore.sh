#!/usr/bin/env bash
# Zaxira nusxadan tiklash. DIQQAT: joriy baza (va berilsa fayllar) to‘liq almashtiriladi!
#   ./scripts/restore.sh backups/db-YYYYmmdd-HHMMSS.sql.gz [backups/storage-YYYYmmdd-HHMMSS.tar.gz] [--yes]
source "$(dirname "$0")/lib.sh"

DB_FILE=""; FILES_FILE=""; ASSUME_YES=false
for arg in "$@"; do
  case "$arg" in
    --yes|-y) ASSUME_YES=true ;;
    *.sql.gz) DB_FILE="$arg" ;;
    *.tar.gz) FILES_FILE="$arg" ;;
    *) die "Noma’lum argument: $arg" ;;
  esac
done
[ -n "$DB_FILE" ] || die "Foydalanish: $0 backups/db-....sql.gz [backups/storage-....tar.gz] [--yes]"
[ -f "$DB_FILE" ] || die "Fayl topilmadi: $DB_FILE"
gzip -t "$DB_FILE" || die "DB nusxasi buzilgan: $DB_FILE"
if [ -n "$FILES_FILE" ]; then
  [ -f "$FILES_FILE" ] || die "Fayl topilmadi: $FILES_FILE"
  gzip -t "$FILES_FILE" || die "Fayllar nusxasi buzilgan: $FILES_FILE"
fi

require_running mysql backend

DB_NAME="$(env_get DB_DATABASE)"; DB_NAME="${DB_NAME:-procurament}"
echo "Tiklanadi: baza «$DB_NAME» ← $DB_FILE${FILES_FILE:+, fayllar ← $FILES_FILE}"
echo "Joriy ma’lumotlar O‘CHIRILADI. Avval joriy holatning zaxirasi olinishi tavsiya etiladi (make backup)."
if [ "$ASSUME_YES" != true ]; then
  read -r -p "Davom etish uchun bazaning nomini yozing ($DB_NAME): " answer
  [ "$answer" = "$DB_NAME" ] || die "Bekor qilindi."
fi

log "Ilova texnik xizmat rejimiga o‘tkazildi, navbat to‘xtatildi"
dc exec -T backend php artisan down --retry=60 >/dev/null || true
dc stop queue-worker scheduler >/dev/null 2>&1 || true

restore_app() {
  dc start queue-worker scheduler >/dev/null 2>&1 || true
  dc exec -T backend php artisan up >/dev/null || true
}
trap restore_app EXIT

log "Baza qayta yaratilmoqda va import qilinmoqda"
dc exec -T mysql sh -c '
  set -e
  cnf=$(mktemp); trap "rm -f $cnf" EXIT
  printf "[client]\nuser=root\npassword=%s\n" "$MYSQL_ROOT_PASSWORD" > "$cnf"
  mysql --defaults-extra-file="$cnf" -e "DROP DATABASE IF EXISTS \`$MYSQL_DATABASE\`; CREATE DATABASE \`$MYSQL_DATABASE\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
  mysql --defaults-extra-file="$cnf" --default-character-set=utf8mb4 "$MYSQL_DATABASE"
' < <(gunzip -c "$DB_FILE")

if [ -n "$FILES_FILE" ]; then
  log "Fayllar tiklanmoqda (storage/app)"
  dc exec -T backend sh -c '
    set -e
    cd /var/www/html/storage
    rm -rf app.restore && mkdir app.restore
    tar -xzf - -C app.restore
    [ -d app.restore/app ] || { echo "Arxivda app/ papkasi yo‘q" >&2; exit 1; }
    rm -rf app.previous && mv app app.previous && mv app.restore/app app && rm -rf app.restore app.previous
    chown -R www-data:www-data app
  ' < "$FILES_FILE"
fi

log "Migratsiyalar (nusxa koddan eski bo‘lsa)"
dc exec -T backend php artisan migrate --force --no-interaction
dc exec -T backend php artisan queue:restart >/dev/null || true

log "Tiklash yakunlandi"
