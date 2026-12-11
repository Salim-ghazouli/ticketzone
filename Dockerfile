# syntax=docker/dockerfile:1

FROM php:8.3-fpm-alpine AS base

RUN apk add --no-cache \
    bash \
    curl \
    git \
    icu-dev \
    libzip-dev \
    oniguruma-dev \
    unzip \
    zip \
    $PHPIZE_DEPS \
    && docker-php-ext-install -j$(nproc) \
    bcmath \
    intl \
    pcntl \
    pdo_mysql \
    zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del $PHPIZE_DEPS

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-ticketzone.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-ticketzone.conf

WORKDIR /var/www/html

EXPOSE 9000
CMD ["php-fpm"]