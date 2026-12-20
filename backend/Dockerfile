# syntax=docker/dockerfile:1
# ---------- base: PHP-FPM + kerakli kengaytmalar ----------
FROM php:8.4-fpm-alpine AS base

RUN apk add --no-cache icu-libs libzip libpng libjpeg-turbo freetype fcgi tzdata su-exec \
 && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev libpng-dev \
        libjpeg-turbo-dev freetype-dev linux-headers \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql bcmath intl zip gd opcache pcntl exif \
 && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/app.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-www.conf
COPY docker/entrypoint.sh /usr/local/bin/app-entrypoint
RUN chmod +x /usr/local/bin/app-entrypoint

ENV PHP_OPCACHE_VALIDATE_TIMESTAMPS=1
WORKDIR /var/www/html
ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm"]

HEALTHCHECK --interval=15s --timeout=5s --retries=5 \
  CMD SCRIPT_NAME=/ping SCRIPT_FILENAME=/ping REQUEST_METHOD=GET cgi-fcgi -bind -connect 127.0.0.1:9000 | grep -q pong || exit 1

# ---------- dev: kod bind-mount qilinadi, UID host bilan mos ----------
FROM base AS dev
ARG UID=1000
ARG GID=1000
RUN apk add --no-cache shadow \
 && groupmod -o -g "${GID}" www-data && usermod -o -u "${UID}" -g www-data www-data
ENV PHP_OPCACHE_VALIDATE_TIMESTAMPS=1

# ---------- vendor: production bog‘liqliklari ----------
FROM base AS vendor
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

# ---------- prod ----------
FROM base AS prod
ENV PHP_OPCACHE_VALIDATE_TIMESTAMPS=0
COPY --from=vendor /var/www/html/vendor ./vendor
COPY . .
RUN rm -f .env \
 && composer dump-autoload --optimize --classmap-authoritative --no-dev \
 && mkdir -p storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache
