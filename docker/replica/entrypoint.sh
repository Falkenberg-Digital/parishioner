#!/bin/sh
# Starts the replica: the deploy user's password from REPLICA_SSH_PASSWORD (the hosting signs in
# with a password only) and, if given, a key from REPLICA_AUTHORIZED_KEY; then SSH, PHP-FPM and
# Apache.
set -eu

printf 'deploy:%s\n' "${REPLICA_SSH_PASSWORD:?the replica needs REPLICA_SSH_PASSWORD}" | chpasswd
install -d -m 700 -o deploy -g deploy /home/deploy/.ssh
printf '%s\n' "${REPLICA_AUTHORIZED_KEY:-}" > /home/deploy/.ssh/authorized_keys
chown deploy:deploy /home/deploy/.ssh/authorized_keys
chmod 600 /home/deploy/.ssh/authorized_keys

/usr/sbin/sshd
php-fpm --daemonize
exec apache2ctl -D FOREGROUND
