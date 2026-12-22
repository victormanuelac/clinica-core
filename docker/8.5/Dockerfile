# syntax=docker/dockerfile:1.7

ARG PHP_VERSION=8.5
FROM php:${PHP_VERSION}-fpm-bookworm AS base

ARG USER_ID=1000
ARG GROUP_ID=1000

ENV DEBIAN_FRONTEND=noninteractive \
    COMPOSER_ALLOW_SUPERUSER=0 \
    HOME=/home/appuser

RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates \
    curl \
    git \
    gnupg \
    libcurl4-openssl-dev \
    libfreetype6-dev \
    libicu-dev \
    libjpeg62-turbo-dev \
    libonig-dev \
    libpng-dev \
    libwebp-dev \
    libxml2-dev \
    libzip-dev \
    mariadb-client \
    unzip \
    zip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        exif \
        gd \
        intl \
        mbstring \
        pcntl \
        pdo_mysql \
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apt-get purge -y --auto-remove -o APT::AutoRemove::RecommendsImportant=false \
    && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN groupadd -g ${GROUP_ID} appuser \
    && useradd -u ${USER_ID} -g ${GROUP_ID} -m -s /bin/bash appuser

WORKDIR /var/www/html

COPY docker/8.5/entrypoint.sh /usr/local/bin/clinica-entrypoint
RUN chmod 755 /usr/local/bin/clinica-entrypoint

FROM base AS composer-deps

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts

FROM node:24-bookworm-slim AS assets

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY --from=composer-deps /var/www/html/vendor ./vendor
COPY resources ./resources
COPY public ./public
COPY vite.config.js ./
RUN npm run build

FROM base AS dev

COPY docker/8.5/php-dev.ini /usr/local/etc/php/conf.d/99-clinica.ini
COPY docker/8.5/php-fpm-pool.conf /usr/local/etc/php-fpm.d/zz-clinica.conf

RUN chown -R appuser:appuser /var/www/html /home/appuser

USER appuser

ENTRYPOINT ["/usr/local/bin/clinica-entrypoint"]
CMD ["php-fpm", "-F"]

FROM base AS prod

COPY docker/8.5/php-prod.ini /usr/local/etc/php/conf.d/99-clinica.ini
COPY docker/8.5/php-fpm-pool.conf /usr/local/etc/php-fpm.d/zz-clinica.conf

COPY --chown=appuser:appuser . /var/www/html
COPY --from=composer-deps --chown=appuser:appuser /var/www/html/vendor /var/www/html/vendor
COPY --from=assets --chown=appuser:appuser /app/public/build /var/www/html/public/build

RUN mkdir -p \
        /var/www/html/storage/app/private \
        /var/www/html/storage/app/public \
        /var/www/html/storage/framework/cache \
        /var/www/html/storage/framework/sessions \
        /var/www/html/storage/framework/views \
        /var/www/html/storage/logs \
        /var/www/html/bootstrap/cache \
    && chown -R appuser:appuser /var/www/html /home/appuser

USER appuser

RUN rm -f /var/www/html/bootstrap/cache/*.php \
    && composer dump-autoload --no-dev --optimize --no-scripts \
    && php artisan package:discover --ansi

ENTRYPOINT ["/usr/local/bin/clinica-entrypoint"]
CMD ["php-fpm", "-F"]

FROM nginx:1.27-alpine AS nginx-static

COPY --from=assets /app/public /var/www/html/public
RUN rm -f /var/www/html/public/hot /var/www/html/public/storage
