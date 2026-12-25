// Pu d'Puff! service worker: cached app shell (offline), notifications.
const CACHE = 'pudpuff-v1.3.0';
const STATIC = ['/app.css?v=28', '/app.js?v=15', '/bricolage.woff2'];
const COQUILLE = '/';

/** Keep the day screen for offline use, never the sign-in page it redirects to when signed out. */
const saveShell = async (c) => {
  const r = await fetch(COQUILLE, { credentials: 'same-origin' });
  if (r.ok && !r.redirected) await c.put(COQUILLE, r);
};

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => Promise.all([c.addAll(STATIC), saveShell(c)])).then(() => self.skipWaiting()).catch(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener('fetch', (e) => {
  const r = e.request;
  const u = new URL(r.url);
  if (r.method !== 'GET' || u.origin !== location.origin) return;
  // Day screen: network first, the last copy when offline
  if (r.mode === 'navigate' && u.pathname === '/') {
    e.respondWith(fetch(r).then((resp) => {
      if (resp.ok && !resp.redirected) { const c = resp.clone(); caches.open(CACHE).then((x) => x.put(COQUILLE, c)); }
      return resp;
    }).catch(() => caches.match(COQUILLE)));
    return;
  }
  // R38: offline, any other navigation falls back to the day screen ("Hors ligne" banner)
  if (r.mode === 'navigate') {
    e.respondWith(fetch(r).catch(() => caches.match(COQUILLE).then((m) => m || Response.error())));
    return;
  }
  // Static files and icons (version number in the URL): cache first
  if (STATIC.includes(u.pathname + u.search) || /^\/(logo\.webp|icon-192\.png|favicon-48\.png|badge-96\.png)$/.test(u.pathname)) {
    e.respondWith(caches.match(r).then((m) => m || fetch(r).then((resp) => {
      if (resp.ok) { const c = resp.clone(); caches.open(CACHE).then((x) => x.put(r, c)); }
      return resp;
    })));
  }
});

self.addEventListener('push', (e) => {
  let d = {};
  try { d = e.data.json(); } catch (_) { d = { title: "Pu d'Puff!", body: e.data ? e.data.text() : '' }; }
  e.waitUntil(self.registration.showNotification(d.title || "Pu d'Puff!", {
    body: d.body || '', icon: '/icon-192.png', badge: '/badge-96.png', tag: d.tag || undefined, data: { url: d.url || '/' },
  }));
});

self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const url = new URL(e.notification.data?.url || '/', self.location.origin).href;
  e.waitUntil(clients.matchAll({ type: 'window', includeUncontrolled: true }).then((ws) => {
    for (const w of ws) if (w.url.startsWith(self.location.origin)) { w.navigate(url); return w.focus(); }
    return clients.openWindow(url);
  }));
});
