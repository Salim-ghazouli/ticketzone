# syntax=docker/dockerfile:1.7

# Stage 1: Base PHP 8.4 FPM Alpine with required extensions
FROM php:8.3-fpm-alpine AS base

RUN apk add --no-cache \
    icu-dev \
    libsodium-dev \
    libzip-dev \
    oniguruma-dev \
    fcgi \
    && docker-php-ext-install -j"$(nproc)" \
    bcmath \
    intl \
    mbstring \
    opcache \
    pcntl \
    pdo_mysql \
    sodium \
    zip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps

COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/opcache.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/www.conf

WORKDIR /var/www/html

# Stage 2: Development & CI stage (includes Composer for Pint, Larastan, Pest)
FROM base AS dev

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN addgroup -g 1000 appgroup \
    && adduser -u 1000 -G appgroup -s /bin/sh -D appuser \
    && chown -R appuser:appgroup /var/www/html

USER appuser

# Stage 3: Production Composer dependencies (no dev packages)
FROM composer:2.8 AS vendor-prod

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --optimize-autoloader \
    --no-scripts

# Stage 4: Hardened Production Runtime (non-root, zero dev dependencies)
FROM base AS production

ENV APP_ENV=production \
    APP_DEBUG=false \
    PHP_OPCACHE_VALIDATE_TIMESTAMPS=0

RUN addgroup -g 1000 appgroup \
    && adduser -u 1000 -G appgroup -s /sbin/nologin -D appuser

COPY --chown=appuser:appgroup . /var/www/html
COPY --from=vendor-prod --chown=appuser:appgroup /app/vendor /var/www/html/vendor

RUN rm -rf tests .github docker Makefile phpstan.neon pint.json \
    && mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache \
    && chown -R appuser:appgroup storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

USER appuser

EXPOSE 9000
CMD ["php-fpm"]