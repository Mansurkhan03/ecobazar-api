#!/bin/sh
set -eu

: "${DATABASE_URL:?Set the external MySQL DATABASE_URL}"
: "${APP_SECRET:?Set a production APP_SECRET}"

# Upload storage can be replaced by a Render persistent disk at runtime.
chown www-data:www-data public/uploads
runuser -u www-data -- php bin/console doctrine:migrations:migrate --no-interaction
exec apache2-foreground
