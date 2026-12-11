# syntax=docker/dockerfile:1
# Image backend PRISM (Laravel API, php-fpm). Dipakai service "app" dan "scheduler".
# Build dari root repo: docker compose build app   (konteks = folder repo, lihat docker-compose.yml)

# PHP ≥ 8.5.12 wajib (PRD Bagian 18). Naikkan patch di sini saat ada rilis keamanan.
ARG PHP_VERSION=8.5.12

# --- base: PHP + ekstensi yang dibutuhkan Laravel, PostgreSQL, dan PhpSpreadsheet ---
FROM php:${PHP_VERSION}-fpm-trixie AS base

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        libpq5 libzip5 libpng16-16t64 libicu76 libfcgi-bin procps \
        libpq-dev libzip-dev libpng-dev libicu-dev; \
    docker-php-ext-install -j"$(nproc)" pdo_pgsql zip gd intl; \
    apt-get purge -y --auto-remove libpq-dev libzip-dev libpng-dev libicu-dev; \
    rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

# --- vendor: dependensi produksi saja (tanpa Pest, Pint, Boost, Faker) ---
FROM base AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress --prefer-dist
COPY backend/ ./
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --no-scripts

# --- runtime ---
FROM base AS runtime

COPY deploy/php/php.ini "$PHP_INI_DIR/conf.d/zz-prism.ini"
COPY deploy/php/www.conf /usr/local/etc/php-fpm.d/zz-prism.conf
COPY deploy/php/entrypoint.sh /usr/local/bin/prism-entrypoint
COPY --from=vendor --chown=www-data:www-data /var/www/html /var/www/html

# Folder storage dibuat di image agar volume bernama mewarisi pemilik www-data saat pertama dibuat
RUN set -eux; \
    chmod +x /usr/local/bin/prism-entrypoint; \
    mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs bootstrap/cache; \
    chown -R www-data:www-data storage bootstrap/cache; \
    php artisan package:discover --ansi

USER www-data

ENTRYPOINT ["prism-entrypoint"]
CMD ["php-fpm"]
