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

# Web Push keys for job alarms. Without host values, fresh ones per run: phones set up earlier must
# turn alarms on again, which they must anyway on the free plan (its database is new on each start).
if [ -z "${VAPID_PUBLIC_KEY:-}" ] || [ -z "${VAPID_PRIVATE_KEY:-}" ]; then
    eval "$(php artisan cooltek:vapid --show --no-ansi --no-interaction | sed 's/^/export /')"
fi

# Render provides the public https:// address of the service.
APP_URL="${APP_URL:-${RENDER_EXTERNAL_URL:-http://localhost}}"
export APP_URL

# Optional extras kept out of Git (see config/cooltek.php): a .tar.gz with one top folder holding
# extras.js and a media/ folder, downloaded at each start when EXTRAS_URL is set on the host.
# EXTRAS_TOKEN (optional) is sent as a bearer token, e.g. a read-only GitHub token for a private
# repository's https://api.github.com/repos/OWNER/REPO/tarball address. A failed download only
# means no extras; the site starts as usual, and the log says what the server answered
# (401: the token is wrong or expired; 404: the address is wrong or the token cannot read the repository).
if [ -n "${EXTRAS_URL:-}" ]; then
    rm -rf /tmp/extras /tmp/extras.tgz
    mkdir -p /tmp/extras
    if [ -n "${EXTRAS_TOKEN:-}" ]; then
        set -- -H "Authorization: Bearer ${EXTRAS_TOKEN}"
    else
        set --
    fi
    status="$(curl -sSL --max-time 60 "$@" -o /tmp/extras.tgz -w '%{http_code}' "$EXTRAS_URL" || true)"
    if [ "$status" = "200" ] \
        && tar -xzf /tmp/extras.tgz -C /tmp/extras --strip-components=1 \
        && [ -f /tmp/extras/extras.js ]; then
        cp /tmp/extras/extras.js public/extras.js
        rm -rf public/extras
        if [ -d /tmp/extras/media ]; then
            cp -r /tmp/extras/media public/extras
        fi
        echo "Extras installed."
    else
        echo "Extras not installed (EXTRAS_URL answered HTTP ${status:-000}, or the file is not a bundle)."
    fi
    rm -rf /tmp/extras /tmp/extras.tgz
    set --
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

# The scheduler (job alarms every minute, the nightly warranty refresh). The free plan has no cron,
# so it runs beside the web server, as the same user (it writes to the same database), whenever the
# service is awake. Its output goes to the service log.
su -p -s /bin/sh -c 'php artisan schedule:work --no-ansi' www-data &

exec apache2-foreground
