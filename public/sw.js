// ReserveBot service worker: installability, an offline page, and cached static files. Nothing else.
// Privacy rule: pages, forms, signed links, photos and every POST always go to the network and are never stored,
// because phones are shared. Bump VERSION to drop every cache on the next activate (also after changing an icon).
const VERSION = 'v1';
const SHELL = `reservebot-shell-${VERSION}`; // precached: the offline page and icons
const STATIC = `reservebot-static-${VERSION}`; // /css, /js, /fonts, loaded once
const KEEP = [SHELL, STATIC];
const OFFLINE = '/offline.html';
const PRECACHE = [OFFLINE, '/favicon.svg', '/favicon-32.png', '/apple-touch-icon.png', '/icons/icon-192.png', '/icons/icon-512.png', '/icons/icon-maskable-512.png'];
// shortcut: oldest-first trim by entry count, not size; a few dozen files per release is all this site has.
const MAX_STATIC = 120;

self.addEventListener('install', event => {
  event.waitUntil((async () => {
    const cache = await caches.open(SHELL);
    // One miss must not stop the worker from installing; the offline page is looked up again at fetch time.
    await Promise.all(PRECACHE.map(url => cache.add(url).catch(() => {})));
    await self.skipWaiting();
  })());
});

self.addEventListener('activate', event => {
  event.waitUntil((async () => {
    for (const name of await caches.keys()) if (!KEEP.includes(name)) await caches.delete(name);
    await self.clients.claim();
  })());
});

// css/js carry ?v=filemtime, so a changed file is a new URL and cache-first can never serve a stale one.
// Fonts are named by weight and never change in place.
const isStatic = url => /^\/(css|js)\//.test(url.pathname) ? url.searchParams.has('v') : url.pathname.startsWith('/fonts/');
const isShell = url => PRECACHE.includes(url.pathname) && url.pathname !== OFFLINE;

async function cacheFirst(event) {
  const cache = await caches.open(STATIC);
  const hit = await cache.match(event.request);
  if (hit) return hit;
  const res = await fetch(event.request);
  if (res.ok && res.type === 'basic') {
    event.waitUntil(cache.put(event.request, res.clone()).then(async () => {
      const keys = await cache.keys();
      await Promise.all(keys.slice(0, Math.max(0, keys.length - MAX_STATIC)).map(k => cache.delete(k)));
    }));
  }
  return res;
}

self.addEventListener('fetch', event => {
  const { request } = event;
  if (request.method !== 'GET') return; // form posts and uploads always need the network
  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;

  if (request.mode === 'navigate') {
    // Network only. The offline page answers only when the network itself fails, never for a server error.
    event.respondWith(fetch(request).catch(async () => (await caches.match(OFFLINE, { cacheName: SHELL })) || Response.error()));
  } else if (isShell(url)) {
    event.respondWith(caches.match(request, { cacheName: SHELL, ignoreSearch: true }).then(hit => hit || fetch(request)));
  } else if (isStatic(url)) {
    event.respondWith(cacheFirst(event));
  }
});
