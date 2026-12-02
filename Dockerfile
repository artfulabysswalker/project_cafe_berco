# syntax=docker/dockerfile:1

# =============================================================
# Cafe Berco — Multi-stage image (dev & staging targets)
# =============================================================

# ---------- Stage 1: Install Composer vendor assets needed by Vite ----------
FROM docker.io/composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --ignore-platform-reqs --no-interaction --no-progress

# ---------- Stage 2: Build frontend assets (Vite) ----------
FROM docker.io/library/node:24-alpine AS frontend

WORKDIR /app

RUN npm install -g npm@latest --no-audit --no-fund

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund --no-progress

COPY . .
COPY --from=vendor /app/vendor/livewire/flux /app/vendor/livewire/flux
RUN npm run build

# ---------- Stage 2: Base PHP-FPM + Nginx runtime ----------
# 8.3-fpm-alpine tracks the latest patch release on the PHP 8.3 branch
FROM docker.io/library/php:8.3-fpm-alpine AS base

ENV PHP_OPCACHE_ENABLE=1

RUN apk add --no-cache \
        curl \
        nginx \
        icu-dev \
        libxml2-dev \
        oniguruma-dev \
        libzip-dev \
        libpng-dev \
        freetype-dev \
        libjpeg-turbo-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql \
        mbstring \
        intl \
        bcmath \
        zip \
        exif \
        gd \
        opcache

COPY --from=docker.io/composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY deploy/nginx-default.conf /etc/nginx/http.d/default.conf
COPY deploy/php-opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini
COPY deploy/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 80

CMD ["/usr/local/bin/entrypoint.sh"]

# ---------- Stage 3: Development target ----------
FROM base AS dev

ENV PHP_OPCACHE_ENABLE=0

RUN apk add --no-cache nodejs npm \
    && npm install -g npm@latest --no-audit --no-fund

COPY . .

RUN composer install --no-interaction --no-progress \
    && php artisan config:clear

COPY --from=frontend /app/node_modules /var/www/html/node_modules
COPY --from=frontend /app/public/build /var/www/html/public/build

RUN chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

# ---------- Stage 4: Staging / Production target ----------
FROM base AS staging

COPY . .

RUN composer install --no-dev --optimize-autoloader --no-interaction --no-progress \
    && php artisan config:clear

COPY --from=frontend /app/public/build /var/www/html/public/build

COPY docker/php-security.ini /usr/local/etc/php/conf.d/zz-security.ini
COPY docker/php-fpm-security.conf /usr/local/etc/php-fpm.d/zz-security.conf

RUN chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
