/**
 * Runs in the background of the browser: keeps the rules available without internet, and shows notifications.
 * Drafts and games always come from the server, because they change all the time.
 */
const CACHE = 'milty-1';
const BASE = new URL('./', self.location).href;
const RULES = BASE + 'rules';

self.addEventListener('install', (e) => {
    // if this fails the browser tries again on the next visit
    e.waitUntil(save_rules().then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
    e.waitUntil(caches.keys()
        .then((names) => Promise.all(names.filter((name) => name.startsWith('milty-') && name !== CACHE).map((name) => caches.delete(name))))
        .then(() => self.clients.claim()));
});

// sent by js/nav.js when the language changes
self.addEventListener('message', (e) => {
    if (e.data === 'save_rules') e.waitUntil(save_rules().catch(() => null));
});

/* ---- Files and pages ---- */

/** The rules page with everything it needs */
async function save_rules() {
    const response = await fetch(RULES, {cache: 'no-cache'});
    if (!response.ok) throw new Error('Could not save the rules');
    const html = await response.clone().text();
    const files = new Set([...html.matchAll(/(?:href|src)="([^"#]+\.(?:css|js|woff2|png|webp)(?:\?[^"]*)?)"/g)]
        .map((match) => new URL(match[1], RULES).href)
        // the symbols of the factions are large and only decoration
        .filter((url) => url.startsWith(BASE) && !url.startsWith(BASE + 'img/factions/')));
    files.add(BASE + 'fonts/staatliches-latin.woff2');

    const cache = await caches.open(CACHE);
    await cache.put(RULES, response);
    await Promise.all([...files].map((url) => cache.match(url).then((saved) => saved || load_file(cache, url).catch(() => null))));
}

/** Loads a file and forgets older versions of it. */
async function load_file(cache, url) {
    const response = await fetch(url);
    if (response.ok) {
        const copy = response.clone();
        const old = await cache.keys(url, {ignoreSearch: true});
        await Promise.all(old.filter((request) => request.url !== url).map((request) => cache.delete(request)));
        await cache.put(url, copy);
    }
    return response;
}

/** These have their version in the link (or never change), so a saved one is always right */
async function from_cache_first(event) {
    const cache = await caches.open(CACHE);
    const url = event.request.url;
    const saved = await cache.match(url);
    if (saved) return saved;

    const is_update = !!await cache.match(url, {ignoreSearch: true});
    try {
        const response = await load_file(cache, url);
        // the website has been updated, so the saved rules are old as well
        if (is_update) event.waitUntil(save_rules().catch(() => null));
        return response;
    } catch (e) {
        const old = await cache.match(url, {ignoreSearch: true});
        if (old) return old;
        throw e;
    }
}

async function page(event) {
    try {
        return await fetch(event.request);
    } catch (e) {
        const is_rules = event.request.url.split(/[?#]/)[0] === RULES;
        const saved = is_rules ? await caches.match(RULES) : null;
        return saved || new Response(NO_CONNECTION, {status: 503, headers: {'Content-Type': 'text/html; charset=UTF-8'}});
    }
}

async function image(event) {
    try {
        return await fetch(event.request);
    } catch (e) {
        const saved = await caches.match(event.request.url);
        if (saved) return saved;
        throw e;
    }
}

self.addEventListener('fetch', (e) => {
    const url = e.request.url;
    if (e.request.method !== 'GET' || !url.startsWith(BASE) || url.startsWith(BASE + 'api/')) return;

    const path = url.slice(BASE.length).split(/[?#]/)[0];
    if (e.request.mode === 'navigate') e.respondWith(page(e));
    else if (/^(css|js|fonts)\//.test(path)) e.respondWith(from_cache_first(e));
    else if (/^img\//.test(path) || /^[^/]+\.png$/.test(path)) e.respondWith(image(e));
});

const NO_CONNECTION = `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>No connection | Milty Draft</title>
<style>
:root { color-scheme: light dark; }
body { max-width: 26em; margin: 18vh auto 0; padding: 0 20px; font: 18px/1.5 'Segoe UI', system-ui, sans-serif; }
a, button { display: block; width: 100%; margin-top: 12px; padding: 12px; border: 0; border-radius: 10px; background: #1f62b3; color: #fff; font: inherit; font-weight: 600; text-align: center; text-decoration: none; cursor: pointer; box-sizing: border-box; }
</style>
</head>
<body>
<h1>No connection</h1>
<p>Drafts and games need the internet. The rules are saved on this device.</p>
<button onclick="location.reload()">Try again</button>
<a href="${RULES}">Open the rules</a>
</body>
</html>`;

/* ---- Notifications ---- */

self.addEventListener('push', (e) => {
    const data = e.data ? e.data.json() : {};
    e.waitUntil(self.clients.matchAll({type: 'window', includeUncontrolled: true}).then((pages) => {
        const is_looking = pages.some((p) => p.visibilityState === 'visible' && is_same_page(p.url, data.url));
        // Safari stops delivering notifications if one isn't shown
        const is_safari = /Safari/.test(navigator.userAgent) && !/Chrome|Chromium|Android/.test(navigator.userAgent);
        if (is_looking && !is_safari) return;

        return self.registration.showNotification(data.title || 'It\'s your turn!', {
            body: data.body || '',
            tag: data.tag,
            renotify: !!data.tag,
            icon: BASE + 'android-chrome-192x192.png',
            badge: BASE + 'img/badge.png',
            vibrate: [200, 100, 200],
            data: {url: data.url || BASE},
        });
    }));
});

self.addEventListener('notificationclick', (e) => {
    e.notification.close();
    const url = e.notification.data.url;
    e.waitUntil(self.clients.matchAll({type: 'window', includeUncontrolled: true}).then((pages) => {
        const open = pages.find((p) => is_same_page(p.url, url));
        return open ? open.focus() : self.clients.openWindow(url);
    }));
});

function is_same_page(a, b) {
    return !!b && a.split(/[?#]/)[0] === b.split(/[?#]/)[0];
}
