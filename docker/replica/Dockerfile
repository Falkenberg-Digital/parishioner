# Deploy replica (ADR-0021 item 9): one container shaped like the shared hosting. Apache serves
# the sites from ~/parishioner/current/public and from ~/sites/replica (ADR-0028) with .htaccess
# honoured and hands PHP to PHP-FPM 8.4
# with the opcode cache on; SSH with rsync lets bin/deploy reach it exactly as it reaches the
# hosting. The PHP base image is the pinned one of the application image (guardrail L1); Apache,
# OpenSSH and rsync come from the same Debian release.
FROM php:8.4.28-fpm-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        apache2 openssh-server rsync curl procps mariadb-client \
        libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql intl zip bcmath gd exif opcache \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod proxy_fcgi rewrite setenvif headers \
    && a2dissite 000-default \
    && useradd --create-home --shell /bin/bash deploy \
    && chmod 755 /home/deploy \
    && mkdir -p /run/sshd \
    && ssh-keygen -A

COPY docker/replica/php.ini /usr/local/etc/php/conf.d/zz-replica.ini
COPY docker/replica/fpm.conf /usr/local/etc/php-fpm.d/zz-replica.conf
COPY docker/replica/sites.conf /etc/apache2/sites-enabled/parishioner.conf
COPY docker/replica/sshd.conf /etc/ssh/sshd_config.d/replica.conf
COPY docker/replica/entrypoint.sh /usr/local/bin/replica-entrypoint

EXPOSE 22 8001 8002
ENTRYPOINT ["/usr/local/bin/replica-entrypoint"]
