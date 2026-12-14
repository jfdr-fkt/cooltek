#!/bin/sh
# Starts Cooltek inside the container (see Dockerfile). Two kinds of installation use this image:
#
# - The online demo (COOLTEK_DEMO=true, Render's free plan, render.yaml). It has no permanent disk:
#   every start (deploy, restart, or waking up after 15 idle minutes) begins with an empty SQLite
#   database, so this script recreates the tables, the starter data and the fictional demo bookings,
#   and makes keys for the run when the host has none.
# - A real installation (compose.yaml, README "Going live"). The database and uploads are kept, so
#   the keys must never change: it refuses to start without them. The starter lists and the first
#   administrator are added once by `php artisan cooltek:install` (server.sh setup), never here, so
#   no password reaches the log.
#
# The first argument picks what the container runs:
#   all        (default) web server and scheduler together, for one-service hosts such as Render
#   web        web server only
#   scheduler  scheduler only: job alarms every minute, the nightly warranty refresh
set -eu
cd /var/www/html

role="${1:-all}"
case "$role" in
    all|web|scheduler) ;;
    *) echo "Unknown role '$role' (use all, web or scheduler)." >&2; exit 1 ;;
esac

if [ "${COOLTEK_DEMO:-false}" = "true" ]; then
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
else
    # A real installation: new keys would make the saved data unreadable (APP_KEY, BLIND_INDEX_KEY)
    # or silence every phone's job alarms (VAPID), so they must come from the host, unchanged.
    missing=""
    for name in APP_KEY BLIND_INDEX_KEY VAPID_PUBLIC_KEY VAPID_PRIVATE_KEY APP_URL; do
        eval "value=\${$name:-}"
        if [ -z "$value" ]; then
            missing="$missing $name"
        fi
    done
    if [ -n "$missing" ]; then
        echo "Cooltek did not start. Missing:$missing (README, \"Going live\")." >&2
        exit 1
    fi
    case "$APP_URL" in
        https://*) ;;
        *) echo "Cooltek did not start: APP_URL must start with https://" >&2; exit 1 ;;
    esac
    if [ "${APP_DEBUG:-false}" != "false" ]; then
        echo "Cooltek did not start: APP_DEBUG must be false (error pages would show internals)." >&2
        exit 1
    fi
fi

# Optional extras kept out of Git (see config/cooltek.php): a .tar.gz with one top folder holding
# extras.js and a media/ folder, downloaded at each start when EXTRAS_URL is set on the host.
# On the demo it may also hold site-media/: the site's own photos and videos, put back below by
# SiteMediaSeeder (the free host forgets uploads at every restart).
# EXTRAS_TOKEN (optional) is sent as a bearer token, e.g. a read-only GitHub token for a private
# repository's https://api.github.com/repos/OWNER/REPO/tarball address. A failed download only
# means no extras; the site starts as usual, and the log says what the server answered
# (401: the token is wrong or expired; 404: the address is wrong or the token cannot read the repository).
if [ "$role" != "scheduler" ] && [ -n "${EXTRAS_URL:-}" ]; then
    rm -rf /tmp/extras /tmp/extras.tgz
    mkdir -p /tmp/extras
    if [ -n "${EXTRAS_TOKEN:-}" ]; then
        set -- -H "Authorization: Bearer ${EXTRAS_TOKEN}"
    else
        set --
    fi
    status="$(curl -sSL --max-time 300 "$@" -o /tmp/extras.tgz -w '%{http_code}' "$EXTRAS_URL" || true)"
    if [ "$status" = "200" ] \
        && tar -xzf /tmp/extras.tgz -C /tmp/extras --strip-components=1 \
        && [ -f /tmp/extras/extras.js ]; then
        cp /tmp/extras/extras.js public/extras.js
        rm -rf public/extras
        if [ -d /tmp/extras/media ]; then
            cp -r /tmp/extras/media public/extras
        fi
        rm -rf storage/app/site-media
        if [ -d /tmp/extras/site-media ]; then
            cp -r /tmp/extras/site-media storage/app/site-media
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

# The web container updates the tables; a separate scheduler starts after it is healthy (compose.yaml).
if [ "$role" != "scheduler" ]; then
    php artisan migrate --force --no-ansi

    if [ "${COOLTEK_DEMO:-false}" = "true" ]; then
        php artisan db:seed --force --no-ansi
        php artisan db:seed --class=DemoSeeder --force --no-ansi
        php artisan db:seed --class=SiteMediaSeeder --force --no-ansi
    fi
fi

# Files written above (database, compiled views) must belong to the web server user.
chown -R www-data:www-data storage bootstrap/cache database public/media

case "$role" in
    scheduler)
        # As the web server user (it reads and writes the same files), as the container's main process.
        if command -v setpriv >/dev/null 2>&1; then
            exec setpriv --reuid=www-data --regid=www-data --init-groups php artisan schedule:work --no-ansi
        fi
        exec su -p -s /bin/sh -c 'exec php artisan schedule:work --no-ansi' www-data
        ;;
    web)
        exec apache2-foreground
        ;;
    *)
        # One-service hosts have no cron: the scheduler runs beside the web server, as the same user,
        # whenever the service is awake. Its output goes to the service log.
        su -p -s /bin/sh -c 'php artisan schedule:work --no-ansi' www-data &
        exec apache2-foreground
        ;;
esac
