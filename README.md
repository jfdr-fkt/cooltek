# Cooltek: Aircon Booking and Servicing System

A web system for **Alex Air-conditioning, Installation and Servicing** (Tagum City). It covers customer booking requests and tracking, the administrator's daily schedule and booking decisions, technicians' job reports and payments, and unit warranty records.

IT 14/L project, UM Tagum College, group Ka-ka-ngku.

| Part | Choice |
| --- | --- |
| Framework | Laravel 13 (PHP 8.3+), Blade, Tailwind CSS 4, Vite, plain JavaScript |
| Database | MySQL 8 (SQLite works for local development; tests use in-memory SQLite) |
| Users | Customers (no account), Administrator, Technician |

## Setup

```sh
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan cooltek:key          # writes BLIND_INDEX_KEY (phone-number lookup secret)
```

### Database

**MySQL (target):** create a database and a dedicated user, then set `DB_*` in `.env`.

```sql
CREATE DATABASE cooltek CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'cooltek_app'@'localhost' IDENTIFIED BY 'a-long-random-password';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES ON cooltek.* TO 'cooltek_app'@'localhost';
```

**SQLite (quick local start):** set `DB_CONNECTION=sqlite` and remove the other `DB_*` lines. The first `migrate` asks to create `database/database.sqlite`: answer yes.

```sh
php artisan migrate --seed       # towns, services, the 5 staff accounts
php artisan db:seed --class=DemoSeeder   # optional fictional bookings (refuses to run in production)
```

The staff seeder prints a **one-time temporary password** for each account. Each person must change it at first login.

### Run

```sh
composer run dev        # or: php artisan serve  +  npm run dev
php artisan test        # feature and unit tests
```

| Page | URL |
| --- | --- |
| Home page with services, photos and videos (customer) | `/` |
| Book a service (customer) | `/book` (`/book?service=ID` preselects a service) |
| Track a booking (customer) | `/track` |
| Staff login | `/staff/login` |
| Change home page photos and videos (admin) | More → Photos & videos (`/admin/media`) |

Until the administrator uploads real photos, the home page shows labelled sample drawings from `public/images/placeholders`. Uploaded files are saved in `public/media` (the files are ignored by git).

### PHP requirements

Extensions: `pdo_mysql` (or `pdo_sqlite`), `gd` with WebP support (photos are re-encoded), `exif` (applies phone-camera rotation; optional), `fileinfo`, `intl`, `sodium`. Uploads of videos up to 40 MB need these `php.ini` values:

```ini
upload_max_filesize = 50M
post_max_size = 55M
```

On the live server, add the scheduler to cron (it rings job alarms every minute, refreshes warranty statuses daily and deletes activity-log IP addresses after 90 days):

```text
* * * * * cd /path/to/cooltek && php artisan schedule:run >> /dev/null 2>&1
```

### Going live

The real installation runs on one small Linux server with Docker:

- `compose.yaml` runs Caddy for HTTPS (a free Let's Encrypt certificate that renews by itself), the app, the scheduler (job alarms every minute) and MySQL 8.4.
- `server.sh` sets the server up, updates it, and makes and restores backups.

The steps below use an **Oracle Cloud Always Free** server (no monthly cost) and a free **DuckDNS** address.

1. **Oracle account.** Sign up at oracle.com/cloud/free.
   - Choose **Singapore** as the home region. It cannot be changed later.
   - Oracle checks a Visa or Mastercard. Virtual and prepaid cards are often refused.
   - Then **upgrade to Pay As You Go** (Billing → Upgrade and Manage Payment). Always Free resources stay free, and an idle free-tier server is not reclaimed.
   - Add a budget alert at ₱1 (Billing → Budgets) so any charge is emailed right away.
2. **Server.** Go to Compute → Instances → Create instance.
   - Image: **Canonical Ubuntu 24.04**.
   - Shape: **Ampere VM.Standard.A1.Flex**, 2 OCPU and 12 GB. If Oracle says "out of capacity", use the AMD **VM.Standard.E2.1.Micro** (1 GB). Both are Always Free.
   - Keep "Assign a public IPv4 address".
   - Under SSH keys, choose **Generate a key pair for me** and download the private key. It is the only way in, so keep it safe.
3. **Open the web ports at Oracle.** Instance → Subnet → Default Security List → Add Ingress Rules. Add source `0.0.0.0/0`, TCP, destination port `80`, then the same rule for port `443`.
4. **Address.** On duckdns.org, set your subdomain's IP to the server's public IP. Choose the name before printing QR stickers or flyers: the stickers and the staff app point to it.
5. **Connect** from PowerShell on your computer. First copy the Firebase key (job alarms in the staff app), then log in:

   ```sh
   scp -i C:\path\to\ssh-key.key "E:\path\to\fcm-key.json" ubuntu@SERVER_IP:~/
   ssh -i C:\path\to\ssh-key.key ubuntu@SERVER_IP
   ```

6. **Install** on the server:

   ```sh
   sudo git clone https://github.com/jfdr-fkt/cooltek.git /opt/cooltek
   cd /opt/cooltek
   sudo ./server.sh setup NAME.duckdns.org ~/fcm-key.json
   ```

   This takes 15 to 40 minutes on a small server:
   - it adds Docker, a swap file and the firewall rule;
   - it makes all the keys and passwords in `/opt/cooltek/.env`, readable by root only;
   - it builds and starts the site, and adds a nightly backup.

   At the end it asks for the owner's name and mobile number, and shows their **temporary password once**. It never goes to a log. The owner adds the other staff on the Staff page.
7. **After the install:**
   - Run `rm ~/fcm-key.json`.
   - Save a copy of `.env` somewhere safe and offline (`sudo cat /opt/cooltek/.env`). Without `APP_KEY` and `BLIND_INDEX_KEY`, a backup cannot be read. Never change them after go-live.
   - Build the staff app with `cooltek.siteUrl=https://NAME.duckdns.org`.

Running it (on the server, in `/opt/cooltek`):

| Task | Command |
| --- | --- |
| Update after a push to GitHub (makes a backup first; database changes are applied on start) | `sudo ./server.sh update` |
| Back up now (also runs every night at 2:30 AM, into `/var/backups/cooltek`: 14 days of database copies, the 3 newest photo archives) | `sudo ./server.sh backup` |
| Put a backup back (asks first, and backs up the current data before replacing it) | `sudo ./server.sh restore /var/backups/cooltek/db-….sql.gz [media-….tar.gz]` |
| What is running, recent log lines | `sudo ./server.sh status` |
| Follow the log | `sudo docker compose logs -f app scheduler` |
| A forgotten admin password | `sudo docker compose exec app php artisan cooltek:reset-password 09XXXXXXXXX` |

Backups stay on the same server, so copy them to another place every week. For example, from your computer: `scp -i C:\path\to\ssh-key.key "ubuntu@SERVER_IP:/var/backups/cooltek/db-*.sql.gz" D:\cooltek-backups\`.

The container will not start a real installation without fixed keys, with an `http://` address, or with `APP_DEBUG` on. The app's port is reachable only through Caddy.

**Another host without Docker:**

- Set `APP_ENV=production`, `APP_DEBUG=false`, an `https://` `APP_URL`, `SESSION_SECURE_COOKIE=true` and `LOG_LEVEL=warning`.
- Run `php artisan config:cache route:cache view:cache` and `npm run build`.
- Run `php artisan cooltek:install` once.
- Add the cron line above.
- Behind a proxy that handles HTTPS (a load balancer, Cloudflare), set `TRUSTED_PROXIES` to the proxy IPs.

### Online demo (Render, free)

For showing the system on phones. `render.yaml` and the `Dockerfile` set everything up.

1. On [render.com](https://render.com), sign in with GitHub.
2. **New → Blueprint**, pick this repository.
3. Enter `DEMO_STAFF_PASSWORD` (12+ characters, letters and numbers). All 5 starter staff accounts (`09170000001` to `09170000005`) use it.
4. **Apply**. The first build takes about 10 minutes; the address is shown at the top of the service page.

How the demo differs from a real installation (`COOLTEK_DEMO=true`):

- A yellow banner says it is a demo, and search engines are asked not to list it.
- The free plan has no permanent disk. After 15 minutes without visitors the service sleeps; the next visit takes about a minute and starts with a fresh database (starter data plus the fictional `DemoSeeder` bookings). Bookings and uploads made during a visit are lost when it sleeps, except photos and videos saved in the optional extras bundle (`site-media/`, see `docker-entrypoint.sh`): `SiteMediaSeeder` puts those back at each start.
- `APP_KEY` and `BLIND_INDEX_KEY` are generated at each start unless set on Render.

## Security and compliance checklist

How each "floor" item is handled. **N/A** means the feature does not exist in this phase.

### Security

| Item | Implementation |
| --- | --- |
| Rate limit login | 20 tries/min per IP (the visitor's own IP, also behind Render and Cloudflare: `TRUSTED_PROXIES` in `render.yaml`), plus a per-account lockout after 5 wrong passwords (1, 5, then 15 minutes). `app/Http/Requests/Auth/LoginRequest.php` |
| Secrets out of Git | `.env` and `.env.*` are ignored; `.env.example` has no values. Tests use their own throwaway keys in `phpunit.xml`. |
| Public DB key / row-level security | No browser-side database access (N/A for Supabase-style keys). Record-level access is enforced in `BookingPolicy`: a technician can open and update only assigned jobs (403 otherwise). |
| Encrypt sensitive data | Customer phone and address, service address, GCash reference, privacy-request details: AES-256 (Laravel `encrypted` cast). The phone number is found through an HMAC blind index (`contact_hash`). Sessions are encrypted. |
| Server-side auth | `auth` + `role:` middleware on every staff route; policies on every job action; deactivated accounts are logged out on their next request. |
| Lock record access | Customers reach a booking only with reference code **and** phone number; access is kept in the session, never as an ID in the URL. |
| Block field tampering | Status, reference code and `confirmed_by` are not mass-assignable; form requests pass only whitelisted fields; `unit_id` must belong to the job's customer. |
| Secure session cookies | HttpOnly, SameSite=Lax, Secure in production, regenerated on login/logout, 120-minute lifetime, no "remember me". |
| Hash passwords | bcrypt (`hashed` cast); minimum 10 characters with letters and numbers; forced change of temporary passwords. |
| Bot protection | Honeypot field plus an encrypted form timestamp (rejects forms sent in under 3 s or older than 2 h), with per-IP and per-phone rate limits. No third-party CAPTCHA. |
| Parameterized queries | Eloquent / query builder only. The few `*Raw` calls contain fixed SQL with no user input. |
| Validate all input | A Form Request for every write: formats, ranges, allowed values, coverage rule, date window. |
| Escape user content | Blade `{{ }}` everywhere. The only `{!! !!}` prints QR code pictures drawn on the server (`App\Support\QrCode`): shapes only, with the label escaped. |
| Restrict file uploads | Home page media only, admins only (`role:admin` + `StoreMediaRequest::authorize`). Allowed: JPG/PNG/WebP photos up to 10 MB and MP4/WebM videos up to 40 MB, typed by content (finfo), not by name; SVG, HTML, PHP and everything else are refused. Photos, and the cover pictures chosen for videos, are decoded and re-encoded to WebP with GD, so EXIF/GPS data and anything hidden in the file are dropped; pixel count is capped. Several files go up one request each, through the same checks. Videos must also start with a real MP4/WebM signature. Stored names are random. `public/media/.htaccess` turns off script execution and directory listing and sends `nosniff` and a locked-down CSP (on nginx, add the same rules to the server block). Every upload, edit and delete is in the activity log. |
| Trim responses | Views receive only needed columns; models hide encrypted fields; the public calendar exposes only date and level. |
| Security headers | Strict CSP with nonce (no `unsafe-eval`, no inline scripts), `X-Frame-Options: DENY`, `nosniff`, Referrer-Policy, Permissions-Policy, COOP/CORP, and HSTS in production. `X-Powered-By` removed. `app/Http/Middleware/SecurityHeaders.php` |
| Force HTTPS | Redirect plus `URL::forceHttps()` in production (after the trusted-proxy check, so it works behind a hosting proxy); HSTS header. The `/up` health check is exempt. Only the visitor's IP and HTTPS are read from the proxy's headers, never the site's own address (forwarded host, port or prefix), so no request can make the site's links point elsewhere. An address with a slash at the end moves to the same address without it (`RemoveTrailingSlash`). |
| Scan dependencies | `composer audit` and `npm audit`: 0 known vulnerabilities at the time of writing. |
| Other | Row locks (`SELECT … FOR UPDATE`) on booking decisions; `no-store` on staff pages; generic login/lookup errors; activity log with masked personal data; destructive DB commands blocked in production; strict Eloquent mode (no lazy loading) outside production. |

### Legal and privacy (RA 10173, Data Privacy Act)

| Item | Implementation |
| --- | --- |
| Privacy policy, terms, refund policy, cookie policy | `/privacy`, `/terms`, `/refunds`, `/cookies`, linked in every footer |
| Cookie notice | Only strictly necessary cookies (session, CSRF), so a notice rather than a consent wall; no analytics or trackers |
| Form consent and age | The booking form needs an explicit, unticked "I am 18 or older and agree" box; staff-entered bookings record verbal consent |
| Data minimization | Only what is needed to do the job: no email, birthday or ID |
| Data deletion and access requests | `/privacy/request`. The administrator verifies the person by phone, then anonymizes them (job and payment counts stay correct) |
| Business details | Name, address, phone and owner in the footer and on the legal pages |
| Third-party SDKs | None: no CDNs, font servers, analytics or chat widgets. The one typeface (Figtree, SIL Open Font License, 20 KB) is self-hosted in `resources/fonts` |
| Dark patterns | No pre-ticked boxes, hidden fees or fake reviews; prices are assessed on site, as stated in the terms |
| Accessibility | Labels on all fields, skip link, visible focus outline, keyboard-usable controls, AA color contrast, status shown as text and not by color alone, `alt`/`aria-hidden` on images and icons; all animation stops when the phone is set to reduce motion |
| Unsubscribe links | N/A: the system sends no marketing email |

## Deviations from the proposal

| Proposal | Built | Why |
| --- | --- | --- |
| Laravel 11 | Laravel 13 | Laravel 11 no longer receives security fixes |
| `contact_number`, `address` as VARCHAR | Encrypted TEXT, plus `contact_hash` | Encryption at rest; the hash allows lookup by phone |
| `service_types` | Added `guide_unit` (jobs/units) | Cleaning is counted per house, installation per unit |
| `bookings` | Added `admin_note` and the `delayed` status | Decline/cancel reasons; jobs moved because of weather or parts |
| `users` | Added `must_change_password` | Temporary passwords must be replaced |
| `activity_logs` | Added `ip_address` | Security audit trail |
| (none) | New `data_requests` table | Data-subject requests under RA 10173 |
| Alpine.js / Breeze | Plain JavaScript, custom auth | Allows a strict CSP without `unsafe-eval`, with no unused registration or reset pages |

### Planned for phase 2

Job alarms (web push), the follow-up list, the dashboard and reports, CSV import, and the "My Units" warranty lookup.

## Before go-live: confirm with the client

- Data retention period (`PRIVACY_RETENTION_YEARS`, default 5) and privacy-request response time (`PRIVACY_RESPONSE_DAYS`, default 15)
- Real staff mobile numbers (the seeder uses placeholders 09170000001–5)
- The business email and Messenger link (`BUSINESS_EMAIL`, `BUSINESS_MESSENGER_URL`)
