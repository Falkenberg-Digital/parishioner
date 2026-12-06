# Application image: PHP-FPM 8.4 with the production extension set, Composer and Node.
# Versions are pinned to exact tags (ADR-0011, guardrail L1); bin/check-images keeps them in step
# with compose.yaml and guardrails.json.
FROM composer:2.11.3 AS composer
FROM node:22.23.5-bookworm AS node

FROM php:8.4.28-fpm-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git procps unzip curl openssh-client rsync libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev mariadb-client \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql intl zip bcmath pcntl gd exif \
    && pecl install pcov-1.0.12 \
    && docker-php-ext-enable pcov \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-parishioner.ini
COPY docker/php/fpm.conf /usr/local/etc/php-fpm.d/zz-parishioner.conf

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer \
    npm_config_cache=/tmp/npm

# The checkout is mounted from the host or runner, owned by another user than the container.
RUN git config --system --add safe.directory /var/www/html

WORKDIR /var/www/html
