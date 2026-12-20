#!/usr/bin/env bash
# Let’s Encrypt sertifikatini birinchi marta olish (webroot). Keyin certbot servisi uni o‘zi yangilaydi.
# Talab: domen DNS A-yozuvi shu serverga yo‘naltirilgan, 80-port ochiq. Sinov: CERTBOT_STAGING=1 make prod-cert
source "$(dirname "$0")/lib.sh"
export COMPOSE="${COMPOSE:-docker compose -f docker-compose.yml -f docker-compose.prod.yml}"
read -r -a COMPOSE_CMD <<< "$COMPOSE"

MODE="${NGINX_MODE:-$(env_get NGINX_MODE)}"
[ "${MODE:-https}" != "proxy" ] || die "NGINX_MODE=proxy: sertifikatni serverdagi nginx boshqaradi (masalan: sudo certbot --nginx -d <domen>). README: «Serverda o‘z nginx’ingiz bo‘lsa»."

DOMAIN="${CERT_DOMAIN:-$(env_get CERT_DOMAIN)}"; DOMAIN="${DOMAIN:-procurament.urtg.uz}"
EMAIL="${CERTBOT_EMAIL:-$(env_get CERTBOT_EMAIL)}"
CERT_DIR="${CERTBOT_DIR:-$(env_get CERTBOT_DIR)}"; CERT_DIR="${CERT_DIR:-./docker/certbot}"
[ -n "$EMAIL" ] && [[ "$EMAIL" != *"<"* ]] || die ".env da CERTBOT_EMAIL ni bering."

mkdir -p "$CERT_DIR/conf" "$CERT_DIR/www"
STAGING=()
[ "${CERTBOT_STAGING:-0}" = "1" ] && STAGING=(--staging)

log "nginx ishga tushirilmoqda (sertifikat bo‘lmasa — ACME rejimida)"
dc up -d nginx

log "Sertifikat so‘ralmoqda: $DOMAIN"
dc run --rm --entrypoint certbot certbot certonly --webroot -w /var/www/certbot \
  -d "$DOMAIN" --email "$EMAIL" --agree-tos --no-eff-email --non-interactive --keep-until-expiring "${STAGING[@]}"

log "nginx HTTPS rejimida qayta ishga tushirilmoqda"
dc restart nginx
dc up -d certbot
log "Tayyor: https://$DOMAIN"
