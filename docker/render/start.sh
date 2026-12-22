#!/bin/sh
set -eu

: "${DATABASE_URL:?Set the external MySQL DATABASE_URL}"
: "${APP_SECRET:?Set a production APP_SECRET}"

# Only generate keys for the built-in paths. Preserve explicitly mounted keys.
default_private=/var/www/html/config/jwt/private.pem
default_public=/var/www/html/config/jwt/public.pem
if [ "${JWT_SECRET_KEY:-$default_private}" = "$default_private" ] && [ "${JWT_PUBLIC_KEY:-$default_public}" = "$default_public" ]; then
    export JWT_SECRET_KEY="$default_private" JWT_PUBLIC_KEY="$default_public"
    install -d -m 0700 -o www-data -g www-data "$(dirname "$default_private")"
    if [ ! -e "$default_private" ] && [ ! -e "$default_public" ]; then
        runuser -u www-data -- php bin/console lexik:jwt:generate-keypair --no-interaction
    fi
fi

runuser -u www-data -- php bin/console shop:check-jwt --no-interaction

# Upload storage can be replaced by a Render persistent disk at runtime.
chown www-data:www-data public/uploads
runuser -u www-data -- php bin/console doctrine:migrations:migrate --no-interaction
export ECOBAZAR_SEED_EMPTY_CATALOG="${ECOBAZAR_SEED_EMPTY_CATALOG:-1}"
runuser -u www-data -- php bin/console shop:bootstrap-render --no-interaction
exec apache2-foreground
