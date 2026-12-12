/*
 * Cooltek service worker.
 *  - Job alarms: shows the Web Push notifications the server sends (AlarmService), with an
 *    "On it" button that answers without opening the site.
 *  - Offline: when a page cannot load, shows a small "No connection" page with the shop's number.
 * Pages are never stored (staff and customer pages hold personal data); only the offline page,
 * the built CSS/JS/fonts (their names change with their content) and the icons are kept.
 */
const CACHE = 'cooltek-v3'; // Raise when an icon changes: icons keep their names, so old copies stay cached otherwise.
const OFFLINE = '/offline';

self.addEventListener('install', (event) => {
    event.waitUntil(
        (async () => {
            const cache = await caches.open(CACHE);
            const response = await fetch(OFFLINE, { cache: 'no-store' });
            const html = await response.clone().text();
            await cache.put(OFFLINE, response);
            // The offline page's own stylesheet and font, so it looks right with no signal.
            const assets = [...html.matchAll(/(?:href|src)="([^"]*\/build\/assets\/[^"]+)"/g)].map((m) => new URL(m[1], self.location.origin).pathname);
            await cache.addAll([...new Set(assets), '/app-icons/icon-192.png', '/app-icons/badge-96.png']);
            await self.skipWaiting();
        })(),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        (async () => {
            const keys = await caches.keys();
            await Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key)));
            await self.clients.claim();
        })(),
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    if (url.pathname.startsWith('/build/assets/') || url.pathname.startsWith('/app-icons/')) {
        event.respondWith(
            (async () => {
                const cache = await caches.open(CACHE);
                const hit = await cache.match(request);
                if (hit) return hit;
                const response = await fetch(request);
                if (response.ok) cache.put(request, response.clone());
                return response;
            })(),
        );
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(async () => (await caches.match(OFFLINE)) ?? Response.error()));
    }
});

/* Only addresses on this site are opened or called from a notification. */
const sameSite = (value) => {
    try {
        const url = new URL(value, self.location.origin);
        return url.origin === self.location.origin ? url.href : null;
    } catch {
        return null;
    }
};

self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch {
        data = { title: 'Cooltek', body: event.data ? event.data.text() : '' };
    }

    const isAlarm = Boolean(data.alarm || data.onItUrl);
    const url = sameSite(data.url) ?? '/';
    event.waitUntil(
        (async () => {
            await self.registration.showNotification(data.title || 'Cooltek', {
                body: data.body || '',
                icon: '/app-icons/icon-192.png',
                badge: '/app-icons/badge-96.png',
                tag: data.tag || 'cooltek',
                // A repeat of the same job's alarm buzzes again instead of updating silently.
                renotify: true,
                requireInteraction: isAlarm,
                // Long and uneven, so it is felt in a pocket on a noisy job site.
                vibrate: isAlarm ? [700, 200, 700, 200, 700, 200, 1400] : [200],
                data: { url, onItUrl: sameSite(data.onItUrl) },
                actions: Array.isArray(data.actions) ? data.actions.slice(0, 2) : [],
            });
            // A Cooltek page open on screen sounds a loud alarm too (app.js), until it is answered.
            if (isAlarm) {
                const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
                windows.forEach((client) => client.postMessage({ type: 'cooltek-alarm', title: data.title || 'Job alarm', body: data.body || '', url }));
            }
        })(),
    );
});

const openPage = async (url) => {
    const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    const open = windows.find((client) => client.url === url && 'focus' in client);
    return open ? open.focus() : self.clients.openWindow(url);
};

self.addEventListener('notificationclick', (event) => {
    const { url, onItUrl } = event.notification.data || {};
    const tag = event.notification.tag;
    event.notification.close();

    if (event.action === 'on-it' && onItUrl) {
        event.waitUntil(
            (async () => {
                try {
                    const response = await fetch(onItUrl, { method: 'POST', credentials: 'omit' });
                    if (!response.ok) throw new Error(String(response.status));
                    await self.registration.showNotification('Got it: you are on it', {
                        body: 'The alarm is off for this job.',
                        icon: '/app-icons/icon-192.png',
                        badge: '/app-icons/badge-96.png',
                        tag,
                    });
                } catch {
                    await openPage(url || '/');
                }
            })(),
        );
        return;
    }

    event.waitUntil(openPage(url || '/'));
});
