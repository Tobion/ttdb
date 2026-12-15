# syntax=docker/dockerfile:1

# PHP runtime: FrankenPHP (Caddy web server with PHP built in), SPEC §6.
# Build context: the repository root (the prod stage copies the application).

FROM composer:2 AS composer

FROM dunglas/frankenphp:1-php8.6 AS frankenphp_base

WORKDIR /app

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl git unzip \
    && rm -rf /var/lib/apt/lists/*

RUN install-php-extensions intl mbstring opcache pdo_pgsql zip

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY --link docker/frankenphp/conf.d/10-app.ini $PHP_INI_DIR/app.conf.d/
COPY --link docker/frankenphp/Caddyfile /etc/frankenphp/Caddyfile
COPY --link docker/frankenphp/sites /etc/frankenphp/sites/

ENV PHP_INI_SCAN_DIR=":$PHP_INI_DIR/app.conf.d"

# Runs as an unprivileged user that may still bind ports 80/443; Caddy keeps certificates in /data.
ARG UID=1000
ARG GID=1000
RUN groupadd -o -g "${GID}" app \
    && useradd -o -u "${UID}" -g app -m app \
    && setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R app:app /data/caddy /config/caddy /app

CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]

HEALTHCHECK --start-period=60s CMD curl -f http://localhost:2019/metrics || exit 1

# Development: the code is mounted from the host (compose.yaml), files keep the host user's ids.
FROM frankenphp_base AS frankenphp_dev

ENV APP_ENV=dev
COPY --link docker/frankenphp/conf.d/20-app.dev.ini $PHP_INI_DIR/app.conf.d/

# Import of the legacy data (PLAN M16) reads the old MariaDB exports – development only.
RUN install-php-extensions pdo_mysql

USER app

# Production: application and dependencies in the image; uploads on volumes (compose.prod.yaml).
FROM frankenphp_base AS frankenphp_prod

ENV APP_ENV=prod
COPY --link docker/frankenphp/conf.d/20-app.prod.ini $PHP_INI_DIR/app.conf.d/

USER app

COPY --chown=app:app composer.* symfony.* ./
RUN composer install --no-cache --prefer-dist --no-dev --no-autoloader --no-scripts --no-progress

COPY --chown=app:app . ./
RUN set -eux; \
    mkdir -p var/cache var/log var/storage public/uploads; \
    composer dump-autoload --classmap-authoritative --no-dev; \
    composer dump-env prod; \
    composer run-script --no-dev post-install-cmd; \
    php bin/console asset-map:compile; \
    chmod +x bin/console
