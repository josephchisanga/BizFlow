/* BizFlow offline support (kept deliberately small).
 *
 * Only one thing works offline: the "Add transaction" page. This worker keeps
 *   - the static files it needs (CSS, scripts, fonts, logo), and
 *   - one saved copy of the Add transaction page,
 * and nothing else. Reports, statements and lists always come from the
 * server so their figures are never out of date. Transactions entered offline
 * are queued by assets/js/offline-queue.js and sent when the network returns.
 * Signing out deletes this cache. */
'use strict';

const CACHE = 'bizflow-offline-v1';
const BASE = new URL(self.registration.scope).pathname.replace(/\/$/, '');
const CREATE_PAGE = BASE + '/transactions/create';
const STATIC_FILES = [
  '/assets/css/styles.css',
  '/assets/js/txn-form.js',
  '/assets/js/offline-queue.js',
  '/assets/img/favicon.png',
  '/assets/img/logo.png',
  '/assets/img/logo-light.png',
  '/assets/fonts/ibm-plex-sans-latin-400-normal.woff2',
  '/assets/fonts/ibm-plex-sans-latin-500-normal.woff2',
  '/assets/fonts/ibm-plex-sans-latin-600-normal.woff2',
  '/assets/fonts/ibm-plex-sans-latin-700-normal.woff2',
  '/assets/fonts/ibm-plex-mono-latin-500-normal.woff2',
].map((p) => BASE + p);

self.addEventListener('install', (event) => {
  event.waitUntil((async () => {
    const cache = await caches.open(CACHE);
    // One missing file must not stop the rest from being saved.
    await Promise.all(STATIC_FILES.map((f) => cache.add(f).catch(() => {})));
    await self.skipWaiting();
  })());
});

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    for (const key of await caches.keys()) {
      if (key !== CACHE) await caches.delete(key);
    }
    await self.clients.claim();
  })());
});

/** Save a fresh copy of the Add transaction page (only if signed in). */
async function saveCreatePage(response) {
  if (!response || !response.ok || response.redirected) return;
  const cache = await caches.open(CACHE);
  await cache.put(CREATE_PAGE, response);
}

self.addEventListener('message', (event) => {
  const msg = event.data || {};
  if (msg.type === 'warm') {
    event.waitUntil(
      fetch(CREATE_PAGE, { credentials: 'same-origin', cache: 'no-store' })
        .then(saveCreatePage)
        .catch(() => {})
    );
  }
});

const OFFLINE_HTML =
  '<!doctype html><html lang="en"><head><meta charset="utf-8">' +
  '<meta name="viewport" content="width=device-width, initial-scale=1"><title>Offline, BizFlow</title></head>' +
  '<body style="font-family:sans-serif;padding:1.5rem;line-height:1.5;color:#1b1a17;background:#f6f3ec">' +
  '<h1 style="font-size:1.3rem">You are offline</h1>' +
  '<p>This page needs an internet connection. To record transactions without internet, ' +
  'open BizFlow once while you are online and signed in. After that, the Add transaction page ' +
  'will work offline.</p></body></html>';

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin || !url.pathname.startsWith(BASE + '/')) return;

  // Page visits: always try the network first so figures are current.
  if (req.mode === 'navigate') {
    event.respondWith((async () => {
      try {
        const res = await fetch(req);
        if (url.pathname === CREATE_PAGE) {
          event.waitUntil(saveCreatePage(res.clone()));
        }
        return res;
      } catch (e) {
        // Offline: show the saved Add transaction page (it explains it is offline).
        const saved = await caches.match(CREATE_PAGE);
        return saved || new Response(OFFLINE_HTML, { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
      }
    })());
    return;
  }

  // Static files: use the saved copy when the exact version is there,
  // otherwise fetch and keep the newest version (dropping older ones).
  if (url.pathname.startsWith(BASE + '/assets/')) {
    event.respondWith((async () => {
      const cache = await caches.open(CACHE);
      const exact = await cache.match(req);
      if (exact) return exact;
      try {
        const res = await fetch(req);
        if (res.ok) {
          const old = await cache.keys(req, { ignoreSearch: true });
          await Promise.all(old.map((k) => cache.delete(k)));
          await cache.put(req, res.clone());
        }
        return res;
      } catch (e) {
        const any = await cache.match(req, { ignoreSearch: true });
        if (any) return any;
        throw e;
      }
    })());
  }
  // Everything else (JSON, uploads) goes straight to the network.
});
