#!/bin/sh
# Starts the replica: the deploy key from REPLICA_AUTHORIZED_KEY, then SSH, PHP-FPM and Apache.
set -eu

install -d -m 700 -o deploy -g deploy /home/deploy/.ssh
printf '%s\n' "${REPLICA_AUTHORIZED_KEY:?the replica needs REPLICA_AUTHORIZED_KEY}" > /home/deploy/.ssh/authorized_keys
chown deploy:deploy /home/deploy/.ssh/authorized_keys
chmod 600 /home/deploy/.ssh/authorized_keys

/usr/sbin/sshd
php-fpm --daemonize
exec apache2ctl -D FOREGROUND
