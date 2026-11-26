// Service worker de Pu d'Puff! : coquille de l'appli en cache (hors ligne), notifications.
const CACHE = 'pudpuff-v1.0.1';
const STATIC = ['/app.css?v=22', '/app.js?v=10', '/bricolage.woff2'];
const COQUILLE = '/';

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(STATIC.concat([COQUILLE]))).then(() => self.skipWaiting()).catch(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener('fetch', (e) => {
  const r = e.request;
  const u = new URL(r.url);
  if (r.method !== 'GET' || u.origin !== location.origin) return;
  // Écran du jour : réseau d'abord, la dernière copie si hors ligne
  if (r.mode === 'navigate' && u.pathname === '/') {
    e.respondWith(fetch(r).then((resp) => {
      if (resp.ok && !resp.redirected) { const c = resp.clone(); caches.open(CACHE).then((x) => x.put(COQUILLE, c)); }
      return resp;
    }).catch(() => caches.match(COQUILLE)));
    return;
  }
  // R38 : hors ligne, toute autre navigation retombe sur l'écran du jour (bandeau « Hors ligne »)
  if (r.mode === 'navigate') {
    e.respondWith(fetch(r).catch(() => caches.match(COQUILLE).then((m) => m || Response.error())));
    return;
  }
  // Fichiers statiques et icônes (numéro de version dans l'adresse) : cache d'abord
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
