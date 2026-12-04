# syntax=docker/dockerfile:1

FROM composer:2 AS composer

FROM php:8.6-fpm AS base

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libicu-dev libpq-dev libonig-dev \
    && docker-php-ext-install -j"$(nproc)" intl mbstring pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY conf.d/app.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /app

FROM base AS dev

ARG UID=1000
ARG GID=1000

RUN groupmod -o -g "${GID}" www-data \
    && usermod -o -u "${UID}" -g "${GID}" www-data \
    && mkdir -p /var/www/.composer \
    && chown -R www-data:www-data /var/www /app

COPY conf.d/dev.ini /usr/local/etc/php/conf.d/zz-dev.ini

USER www-data
