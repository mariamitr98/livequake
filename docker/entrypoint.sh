#!/bin/sh

set -eu

cd /var/www/html

SECRETS_FILE=storage/app/private/docker-secrets.env

if [ ! -s "$SECRETS_FILE" ]; then
    echo "LiveQuake initialization is missing." >&2
    exit 1
fi

set -a
. "$SECRETS_FILE"
set +a

exec docker-php-entrypoint "$@"
