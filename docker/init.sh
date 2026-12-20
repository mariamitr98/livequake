#!/bin/sh

set -eu

cd /var/www/html

mkdir -p \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/testing \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

SECRETS_FILE=storage/app/private/docker-secrets.env

if [ ! -s "$SECRETS_FILE" ]; then
    umask 077

    APP_KEY="$(php -r 'echo "base64:".base64_encode(random_bytes(32));')"
    REVERB_APP_SECRET="$(php -r 'echo bin2hex(random_bytes(32));')"

    printf 'APP_KEY=%s\nREVERB_APP_SECRET=%s\n' \
        "$APP_KEY" "$REVERB_APP_SECRET" > "${SECRETS_FILE}.tmp"

    mv "${SECRETS_FILE}.tmp" "$SECRETS_FILE"
fi

umask 022

set -a
. "$SECRETS_FILE"
set +a

chown -R www-data:www-data storage bootstrap/cache
chmod 600 "$SECRETS_FILE"

su -s /bin/sh -c 'php artisan migrate --force' www-data

echo "LiveQuake initialization completed."
