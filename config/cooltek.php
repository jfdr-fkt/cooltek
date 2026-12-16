<?php

/*
|--------------------------------------------------------------------------
| Cooltek business configuration
|--------------------------------------------------------------------------
|
| Business facts come from the project proposal (interview with the client).
| Contact details are read from the environment so that no personal data is
| committed to Git. Items marked "confirm with client" must be verified in the
| follow-up visit before go-live.
|
*/

return [

    'business' => [
        'name' => 'Alex Air-conditioning, Installation and Servicing',
        'short_name' => 'Alex Aircon',
        'address' => env('BUSINESS_ADDRESS', 'Tagum City, Davao del Norte'),
        'established' => 2018,
        'phone' => env('BUSINESS_PHONE'),
        'email' => env('BUSINESS_EMAIL'),
        'messenger_url' => env('BUSINESS_MESSENGER_URL'),
    ],

    // Languages anyone can switch to on every page (English is the source text and the fallback).
    // Names are written in their own language, so each is recognisable whatever is showing.
    'locales' => [
        'en' => 'English',
        'ceb' => 'Bisaya',
        'fil' => 'Filipino',
    ],

    'booking' => [
        // How many days ahead a booking can be asked for (two weeks), online or by staff.
        'days_ahead' => 14,

        // Defaults until the Administrator changes them on the Settings page (App\Support\BookingWindow).
        // Requests for tomorrow close at this time (24-hour, shop time); later ones start the day after.
        'cutoff_time' => '17:00',
        // Days of the week customers can book (1 = Monday ... 7 = Sunday).
        'open_days' => [1, 2, 3, 4, 5, 6, 7],

        // Largest number of houses or units accepted in one online request.
        'max_units' => 10,

        // Bot protection: a real person needs at least this many seconds to fill the form.
        'min_form_seconds' => 3,

        // Forms older than this are rejected (stale or replayed).
        'max_form_minutes' => 120,
    ],

    // The optional "pin my house" map on the booking forms (App\Support\MapPin).
    'map' => [
        // OpenStreetMap's own tiles: free with the credit shown on the map, for a site of this size.
        // The Content Security Policy allows pictures from this host only.
        'tiles' => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
        'attribution' => '© OpenStreetMap',

        // Where the map opens before a pin is set: about the middle of the town picked (by area_name),
        // else the shop's area. Only a starting view; the customer moves the map onto their house.
        'start' => [7.4479, 125.8077],
        'towns' => [
            'Tagum' => [7.4479, 125.8077],
            'Mawab' => [7.5064, 125.9253],
            'Panabo' => [7.3075, 125.6836],
            'Tibungco (Bunawan)' => [7.1990, 125.6400],
            'Maco' => [7.3622, 125.8550],
            'Pantukan' => [7.1273, 125.8988],
            'Mabini' => [7.2990, 125.8590],
        ],

        // A pin must be inside the Philippines: [south, west, north, east].
        'bounds' => [4.5, 116.0, 21.5, 127.0],
    ],

    'alarms' => [
        // The first phone alarm rings this many minutes before a job's time...
        'lead_minutes' => 30,

        // ...then again every this many minutes until someone answers (On it, Delay, Send a technician).
        'repeat_minutes' => 10,

        // A job this long past its time no longer rings.
        'give_up_minutes' => 120,
    ],

    'followups' => [
        // An aircon is due for cleaning this many months after its last one (or its installation).
        'cleaning_every_months' => 12,

        // Calls show up this many days before the cleaning is due, so the day can be planned.
        'days_ahead' => 7,

        // A warranty ending within this many days is worth a call (a check-up while it still covers).
        'warranty_days' => 14,
    ],

    'push' => [
        // Web Push (VAPID) keys: php artisan cooltek:vapid. Without them alarms still show on the
        // dashboard, they just do not reach phones.
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),

        // The Cooltek Staff Android app is reached through Firebase: the service account key file's
        // path, or its JSON in base64. A secret: Render keeps it in the service's environment.
        'app_credentials' => env('FCM_CREDENTIALS'),

        // Push services of the browsers people use. Alarms are only ever sent to these hosts, so a
        // made-up "subscription" cannot make the server call any other address.
        'hosts' => [
            'fcm.googleapis.com',
            'push.services.mozilla.com',
            'push.apple.com',
            'notify.windows.com',
        ],
    ],

    'stickers' => [
        // QR stickers for aircons: one printed sheet (A4 or letter) holds 3 x 8 stickers of 63 x 32 mm.
        'per_sheet' => 24,

        // No new sheet while this many printed stickers are still unused.
        'max_unused' => 240,
    ],

    'warranty' => [
        'shop_months' => 3,
        'citi_parts_years' => 1,
        'citi_compressor_years' => 5,
    ],

    'media' => [
        // Home page photos and videos (Photos & videos page). Sizes in kilobytes.
        'max_image_kb' => 10240,
        'max_video_kb' => 40960,
        // Photos larger than this are scaled down; a small copy is made for phones.
        'image_width' => 1600,
        'thumb_width' => 640,
        // Pictures with more pixels than this are refused (protects server memory).
        'max_image_pixels' => 40_000_000,
        'max_gallery_items' => 24,
    ],

    'security' => [
        // Secret key for the phone-number lookup hash (blind index). Keep it in .env only.
        // It is separate from APP_KEY so that rotating APP_KEY does not break phone lookups.
        'blind_index_key' => env('BLIND_INDEX_KEY'),

        // Hosting proxy that terminates HTTPS in front of the app: "*" (the server that connects)
        // or a comma-separated list of IPs and ranges, which may include REMOTE_ADDR and
        // PRIVATE_SUBNETS (render.yaml). Empty (default): no proxy headers are trusted.
        'trusted_proxies' => env('TRUSTED_PROXIES'),
    ],

    'privacy' => [
        // Confirm with client: how long records are kept after the last service.
        'retention_years' => (int) env('PRIVACY_RETENTION_YEARS', 5),
        // Confirm with client: how many days the shop takes to act on a privacy request.
        'response_days' => (int) env('PRIVACY_RESPONSE_DAYS', 15),
        // IP addresses in the activity log are deleted after this many days (cooltek:clear-old-ips).
        'ip_retention_days' => (int) env('PRIVACY_IP_RETENTION_DAYS', 90),
        'policy_updated' => '2026-12-17',
        'minimum_age' => 18,
    ],

    'demo' => [
        // Online demo for presentations: shows a "not a real shop" banner, hides the
        // site from search engines and allows the fictional demo bookings to be seeded.
        'enabled' => (bool) env('COOLTEK_DEMO', false),
        // Shared password for the starter staff accounts on the demo (set as a secret on
        // the host, never in Git). Empty: each account gets a random one-time password.
        'staff_password' => env('DEMO_STAFF_PASSWORD'),
    ],

    // Optional script with small extras for the customer pages, kept out of Git. It is loaded
    // only when this file exists in public/ (on Render it is downloaded at start-up when
    // EXTRAS_URL is set, see docker-entrypoint.sh). No file, nothing loaded.
    'extras_script' => 'extras.js',

];
