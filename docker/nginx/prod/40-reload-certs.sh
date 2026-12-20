#!/bin/sh
# Certbot yangilagan sertifikatni olish uchun nginx konfiguratsiyasini har 12 soatda qayta yuklaydi.
( while :; do sleep 43200; nginx -s reload >/dev/null 2>&1 || true; done ) &
