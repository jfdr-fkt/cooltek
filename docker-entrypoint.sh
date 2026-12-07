#!/bin/sh
# Starts Cooltek inside the container (see Dockerfile).
#
# The free Render plan has no permanent disk: every start (deploy, restart, or waking up
# after 15 idle minutes) begins with an empty SQLite database. This script recreates the
# tables and the starter data, plus the fictional demo bookings when COOLTEK_DEMO=true.
set -eu
cd /var/www/html

# Secrets: use the host's values if set; otherwise make fresh ones for this run
# (safe here because the database is also new on every start).
if [ -z "${APP_KEY:-}" ]; then
    APP_KEY="$(php artisan key:generate --show --no-ansi --no-interaction)"
    export APP_KEY
fi
if [ -z "${BLIND_INDEX_KEY:-}" ]; then
    BLIND_INDEX_KEY="$(php artisan cooltek:key --show --no-ansi --no-interaction)"
    export BLIND_INDEX_KEY
fi

# Render provides the public https:// address of the service.
APP_URL="${APP_URL:-${RENDER_EXTERNAL_URL:-http://localhost}}"
export APP_URL

# Optional extras script kept out of Git (see config/cooltek.php): on Render it is a Secret File.
if [ -f /etc/secrets/extras.js ]; then
    cp /etc/secrets/extras.js public/extras.js
fi

if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
    touch "${DB_DATABASE:-database/database.sqlite}"
fi

php artisan config:cache --no-ansi
php artisan route:cache --no-ansi
php artisan view:cache --no-ansi
php artisan migrate --force --no-ansi
php artisan db:seed --force --no-ansi

if [ "${COOLTEK_DEMO:-false}" = "true" ]; then
    php artisan db:seed --class=DemoSeeder --force --no-ansi
fi

# Files written above (database, compiled views) must belong to the web server user.
chown -R www-data:www-data storage bootstrap/cache database public/media

exec apache2-foreground
