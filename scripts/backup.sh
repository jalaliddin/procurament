#!/usr/bin/env bash
# MySQL (mysqldump --single-transaction) va yuklangan fayllar (storage/app) zaxira nusxasi.
#   make backup            — local
#   make prod-backup       — production (cron uchun ham)
# Sozlamalar: BACKUP_DIR (standart: backups), KEEP_DAYS (standart: 14)
source "$(dirname "$0")/lib.sh"

BACKUP_DIR="${BACKUP_DIR:-backups}"
KEEP_DAYS="${KEEP_DAYS:-14}"
STAMP="$(date +%Y%m%d-%H%M%S)"
DB_FILE="$BACKUP_DIR/db-$STAMP.sql.gz"
FILES_FILE="$BACKUP_DIR/storage-$STAMP.tar.gz"

require_running mysql backend
umask 077
mkdir -p "$BACKUP_DIR"

log "MySQL dump → $DB_FILE"
# Parol konteyner ichidagi muhitdan olinadi va vaqtinchalik defaults-faylga yoziladi (buyruq qatorida ko‘rinmaydi).
dc exec -T mysql sh -c '
  set -e
  cnf=$(mktemp); trap "rm -f $cnf" EXIT
  printf "[client]\nuser=root\npassword=%s\n" "$MYSQL_ROOT_PASSWORD" > "$cnf"
  mysqldump --defaults-extra-file="$cnf" --single-transaction --quick --routines --triggers --events \
    --no-tablespaces --set-gtid-purged=OFF --default-character-set=utf8mb4 "$MYSQL_DATABASE"
' | gzip -9 > "$DB_FILE.part"
gzip -t "$DB_FILE.part"
mv "$DB_FILE.part" "$DB_FILE"

log "Fayllar (storage/app) → $FILES_FILE"
dc exec -T backend tar -C /var/www/html/storage -czf - app > "$FILES_FILE.part"
gzip -t "$FILES_FILE.part"
mv "$FILES_FILE.part" "$FILES_FILE"

if [ "$KEEP_DAYS" -gt 0 ] 2>/dev/null; then
  find "$BACKUP_DIR" -maxdepth 1 -type f \( -name 'db-*.sql.gz' -o -name 'storage-*.tar.gz' \) -mtime +"$KEEP_DAYS" -print -delete \
    | sed 's/^/  eski nusxa o‘chirildi: /'
fi

log "Tayyor: $(du -h "$DB_FILE" | cut -f1) (DB), $(du -h "$FILES_FILE" | cut -f1) (fayllar)"
log "Tiklash: make restore f=$DB_FILE files=$FILES_FILE"
