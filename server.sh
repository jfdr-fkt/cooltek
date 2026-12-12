#!/usr/bin/env bash
# Runs a real installation of Cooltek on one Ubuntu server (README, "Going live"; compose.yaml).
# Kept in /opt/cooltek (a copy of this repository). Every command needs sudo.
#
#   sudo ./server.sh setup DOMAIN [FCM_KEY_FILE]   first time: Docker, firewall, keys, start, first admin
#   sudo ./server.sh update                        after a push to GitHub: backup, pull, rebuild, restart
#   sudo ./server.sh backup                        database + photos into /var/backups/cooltek (nightly by cron)
#   sudo ./server.sh restore DB_FILE [MEDIA_FILE]  put a backup back (asks first, backs up the current data)
#   sudo ./server.sh status                        what is running, and the latest log lines
set -euo pipefail
cd "$(dirname "$(readlink -f "$0")")"

BACKUPS=/var/backups/cooltek
KEEP_DB=14   # nightly database copies kept (two weeks)
KEEP_MEDIA=3 # photo/video archives kept (they are large)
IMAGE=cooltek-app

step() { printf '\n== %s\n' "$*"; }
fail() { printf 'Stopped: %s\n' "$*" >&2; exit 1; }

# The database's own login, read inside the db container (never on this server's command line).
DUMP='MYSQL_PWD="$MYSQL_PASSWORD" exec mysqldump --single-transaction --no-tablespaces -u"$MYSQL_USER" "$MYSQL_DATABASE"'
LOAD='MYSQL_PWD="$MYSQL_PASSWORD" exec mysql -u"$MYSQL_USER" "$MYSQL_DATABASE"'
EMPTY='MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot -e "DROP DATABASE IF EXISTS \`$MYSQL_DATABASE\`; CREATE DATABASE \`$MYSQL_DATABASE\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"'

setup() {
    local domain="${1:-}" fcm_file="${2:-}"

    [[ "$domain" =~ ^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$ ]] \
        || fail "give the site's address, e.g. sudo ./server.sh setup cooltek-aircon.duckdns.org"
    if [ -n "$fcm_file" ] && [ ! -r "$fcm_file" ]; then
        fail "cannot read $fcm_file"
    fi

    step "Time zone: Asia/Manila (the nightly backup runs at 2:30 AM)"
    timedatectl set-timezone Asia/Manila

    step "Swap file, so building on a small server does not run out of memory"
    if [ -z "$(swapon --show --noheadings)" ]; then
        fallocate -l 2G /swapfile
        chmod 600 /swapfile
        mkswap /swapfile >/dev/null
        swapon /swapfile
        grep -q '^/swapfile ' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
        echo "2 GB swap added."
    else
        echo "Swap already on."
    fi

    # Before Docker is installed, so the saved rules hold only the server's own (Docker adds its own at start).
    step "Firewall: let web traffic in (ports 80 and 443)"
    open_web_ports

    step "Docker"
    if ! command -v docker >/dev/null || ! docker compose version >/dev/null 2>&1; then
        apt-get update -q
        DEBIAN_FRONTEND=noninteractive apt-get install -y -q docker.io docker-compose-v2
        DEBIAN_FRONTEND=noninteractive apt-get install -y -q docker-buildx || echo "(docker-buildx not available; the older builder works too)"
    fi
    systemctl enable --now docker >/dev/null
    docker compose version

    step "Building Cooltek (10 to 30 minutes on a small server)"
    docker build -t "$IMAGE" .

    step "Keys and passwords (.env)"
    if [ -f .env ]; then
        echo ".env already exists: kept as it is."
    else
        make_env "$domain" "$fcm_file"
        echo ".env made (readable by root only)."
    fi

    step "Starting (the first start sets up the database and the HTTPS certificate)"
    docker compose up -d --wait --wait-timeout 600

    step "Starter lists and the first administrator"
    local tries=0
    until docker compose exec app php artisan cooltek:install; do
        tries=$((tries + 1))
        [ "$tries" -lt 3 ] || fail "the first administrator was not added; run: sudo docker compose exec app php artisan cooltek:install"
        echo "Try again."
    done

    step "Nightly backup at 2:30 AM"
    cat > /etc/cron.d/cooltek-backup <<CRON
PATH=/usr/sbin:/usr/bin:/sbin:/bin
30 2 * * * root $PWD/server.sh backup >> /var/log/cooltek-backup.log 2>&1
CRON
    echo "Added (/etc/cron.d/cooltek-backup). Log: /var/log/cooltek-backup.log"

    step "Done: https://$domain"
    echo "Staff log in at https://$domain/staff/login with the number and temporary password above."
    echo "Next: save a copy of .env somewhere safe and offline (sudo cat $PWD/.env)."
    if [ -n "$fcm_file" ]; then
        echo "The Firebase key is now in .env; delete the uploaded copy: rm $fcm_file"
    fi
}

open_web_ports() {
    local port changed=0
    for port in 80 443; do
        if ! iptables -C INPUT -p tcp --dport "$port" -m conntrack --ctstate NEW -j ACCEPT 2>/dev/null; then
            iptables -I INPUT 1 -p tcp --dport "$port" -m conntrack --ctstate NEW -j ACCEPT
            changed=1
        fi
    done
    if [ "$changed" = 1 ] && command -v netfilter-persistent >/dev/null; then
        netfilter-persistent save >/dev/null
    fi
    echo "Ports 80 and 443 open on this server. (Oracle's own list must allow them too: README.)"
}

make_env() {
    local domain="$1" fcm_file="$2" fcm="" vapid
    if [ -n "$fcm_file" ]; then
        fcm="$(base64 -w0 < "$fcm_file")"
    fi
    vapid="$(docker run --rm "$IMAGE" php artisan cooltek:vapid --show --no-ansi | grep '^VAPID_')"
    grep -q '^VAPID_PRIVATE_KEY=.' <<< "$vapid" || fail "could not make the job alarm (VAPID) keys"

    (
        umask 077
        cat > .env <<ENV
# Cooltek server settings and secrets, made by ./server.sh setup. Never commit or share this file.
# Keep a copy somewhere safe and offline: APP_KEY and BLIND_INDEX_KEY unlock the saved customer data
# (a backup cannot be read without them), and new VAPID keys would silence every phone's job alarms.
# Never change these after go-live. After editing the optional lines: sudo docker compose up -d
SITE_DOMAIN=$domain
APP_KEY=base64:$(openssl rand -base64 32)
BLIND_INDEX_KEY=$(openssl rand -hex 32)
$vapid
DB_PASSWORD=$(openssl rand -hex 24)
DB_ROOT_PASSWORD=$(openssl rand -hex 24)
FCM_CREDENTIALS=$fcm

# Optional: link to the staff app's APK, and the business details shown to customers.
STAFF_APP_URL=
BUSINESS_PHONE=
BUSINESS_EMAIL=
BUSINESS_MESSENGER_URL=
ENV
    )
}

backup() {
    local stamp db media
    stamp="$(date +%Y-%m-%d-%H%M)"
    db="$BACKUPS/db-$stamp.sql.gz"
    media="$BACKUPS/media-$stamp.tar.gz"

    # Personal data (RA 10173): only root and the server's admin group (the ubuntu user) may read it.
    install -d -m 750 -o root -g adm "$BACKUPS"
    umask 027

    docker compose exec -T db sh -c "$DUMP" | gzip > "$db.part" \
        || { rm -f "$db.part"; fail "database backup failed"; }
    zcat "$db.part" | tail -n 1 | grep -q 'Dump completed' \
        || { rm -f "$db.part"; fail "database backup is incomplete"; }
    mv "$db.part" "$db"

    docker compose exec -T app tar -C public -czf - media > "$media.part" \
        || { rm -f "$media.part"; fail "photo backup failed"; }
    mv "$media.part" "$media"
    chgrp adm "$db" "$media"

    keep_newest 'db-*.sql.gz' "$KEEP_DB"
    keep_newest 'media-*.tar.gz' "$KEEP_MEDIA"
    echo "$(date '+%F %T') backup done: $db ($(du -h "$db" | cut -f1)), $media ($(du -h "$media" | cut -f1))"
}

# Deletes the older backups of one kind, keeping the newest few.
keep_newest() {
    find "$BACKUPS" -maxdepth 1 -type f -name "$1" -printf '%T@ %p\n' \
        | sort -rn | tail -n +"$(($2 + 1))" | cut -d' ' -f2- \
        | xargs -r -d '\n' rm -f --
}

restore() {
    local db_file="${1:-}" media_file="${2:-}" answer

    if [ ! -f "$db_file" ]; then
        echo "Give a database backup, e.g. sudo ./server.sh restore $BACKUPS/db-....sql.gz [media-....tar.gz]"
        echo "Newest backups:"
        find "$BACKUPS" -maxdepth 1 -type f -name '*.gz' -printf '%T@ %p\n' 2>/dev/null | sort -rn | head -n 6 | cut -d' ' -f2-
        exit 1
    fi
    gzip -t "$db_file" || fail "$db_file is damaged"
    if [ -n "$media_file" ]; then
        gzip -t "$media_file" || fail "$media_file is damaged"
    fi

    read -r -p "This replaces ALL current data with $db_file. Type RESTORE to continue: " answer
    [ "$answer" = "RESTORE" ] || fail "cancelled; nothing changed"

    step "Backing up the current data first"
    backup

    step "Restoring"
    docker compose stop app scheduler
    docker compose exec -T db sh -c "$EMPTY"
    gunzip -c "$db_file" | docker compose exec -T db sh -c "$LOAD"
    docker compose up -d --wait --wait-timeout 600
    if [ -n "$media_file" ]; then
        docker compose exec -T app tar -C public -xzf - < "$media_file"
    fi
    echo "Restored. Staff who were logged in must log in again."
}

update() {
    step "Backup before updating"
    backup
    step "Getting the new version"
    git pull --ff-only
    step "Building"
    docker build -t "$IMAGE" .
    step "Restarting (database changes are applied on start)"
    docker compose up -d --wait --wait-timeout 600
    docker image prune -f >/dev/null
    echo "Updated to $(git log -1 --format='%h %s')."
}

status() {
    docker compose ps
    docker compose logs --tail=15 app scheduler
}

[ "$(id -u)" -eq 0 ] || fail "run it with sudo: sudo ./server.sh ${1:-help}"

case "${1:-}" in
    setup) shift; setup "$@" ;;
    update) update ;;
    backup) backup ;;
    restore) shift; restore "$@" ;;
    status) status ;;
    *) sed -n '2,9p' "$0" | sed 's/^# \{0,1\}//'; exit 1 ;;
esac
