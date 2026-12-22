/* Urban Guard — Service Worker: cache aset statis + Web Push. API TIDAK pernah di-cache. */
const V = 'ug-v15';
const ASET = ['/assets/vendor/alpine.min.js', '/assets/css/ug.css', '/assets/css/admin.css', '/assets/js/core.js', '/assets/js/ui.js', '/assets/js/device.js', '/assets/js/satpam.js', '/assets/js/admin.js', '/icons/ug-192-any.png', '/manifest.webmanifest'];

self.addEventListener('install', (e) => { e.waitUntil(caches.open(V).then((c) => c.addAll(ASET).catch(() => {})).then(() => self.skipWaiting())); });
self.addEventListener('activate', (e) => { e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k !== V).map((k) => caches.delete(k)))).then(() => self.clients.claim())); });

self.addEventListener('fetch', (e) => {
  const r = e.request, u = new URL(r.url);
  if (r.method !== 'GET' || u.origin !== location.origin || u.pathname.startsWith('/api/')) return;
  if (r.mode === 'navigate') { // halaman: jaringan dulu, jatuh ke cache/offline
    e.respondWith(fetch(r).then((res) => { const cp = res.clone(); caches.open(V).then((c) => c.put(r, cp)); return res; }).catch(() => caches.match(r).then((m) => m || caches.match('/offline'))));
    return;
  }
  if (u.pathname.startsWith('/assets/') || u.pathname.startsWith('/icons/')) { // aset: cache dulu, perbarui di latar
    // URL aset membawa ?v=<waktu ubah>, jadi versi baru = URL baru (tidak pernah tertukar dengan versi lama).
    e.respondWith(caches.match(r).then((m) => {
      const net = fetch(r).then((res) => {
        if (res.ok) caches.open(V).then(async (c) => { await c.put(r, res.clone()); for (const k of await c.keys()) { const x = new URL(k.url); if (x.pathname === u.pathname && x.search !== u.search) c.delete(k); } });
        return res;
      }).catch(() => m);
      return m || net;
    }));
  }
});

/* Bukti ke server bahwa notifikasi tampil / dibuka di HP ini (token bertanda tangan dari isi push). */
const bukti = (t, j) => (t ? fetch(new URL('api/v1/push/bukti', self.registration.scope), { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ t, j }), keepalive: true }).catch(() => {}) : Promise.resolve());

self.addEventListener('push', (e) => {
  let d = {}; try { d = e.data ? e.data.json() : {}; } catch { d = { title: 'Urban Guard', body: e.data && e.data.text() }; }
  const tinggi = d.prioritas === 'TINGGI';
  e.waitUntil(self.registration.showNotification(d.title || 'Urban Guard', {
    body: d.body || '', tag: d.tag || undefined, renotify: true, requireInteraction: tinggi,
    vibrate: tinggi ? [300, 150, 300, 150, 600] : [120], icon: '/icons/ug-192-any.png', badge: '/icons/ug-192-any.png', data: { url: (d.data && d.data.url) || '/', bukti: d.bukti },
  }).then(() => bukti(d.bukti, 'TAMPIL')));
});
self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const url = (e.notification.data && e.notification.data.url) || '/';
  e.waitUntil(bukti(e.notification.data && e.notification.data.bukti, 'DIBUKA'));
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((cs) => { for (const c of cs) { if ('focus' in c) { c.navigate && c.navigate(url).catch(() => {}); return c.focus(); } } return self.clients.openWindow(url); }));
});
