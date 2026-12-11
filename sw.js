// Service worker Gaji ART.
// Halaman PHP & api.php selalu diambil langsung dari server (data gaji harus terbaru, tidak pernah di-cache).
// Aset statis (CSS/JS/ikon/font) di-cache supaya cepat; bila server tidak terjangkau tampil offline.html.
// Naikkan versi CACHE setiap kali file di assets/ diubah.
const CACHE = 'gaji-art-v5';
const PRECACHE = ['offline.html', 'assets/icons/icon-192.png'];

self.addEventListener('install', e => {
  e.waitUntil(caches.open(CACHE).then(c => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', e => {
  e.waitUntil(caches.keys()
    .then(keys => Promise.all(keys.filter(k => k !== CACHE).map(k => caches.delete(k))))
    .then(() => self.clients.claim()));
});

self.addEventListener('fetch', e => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);

  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).catch(() => caches.match('offline.html')));
    return;
  }

  const statis = (url.origin === location.origin && url.pathname.includes('/assets/')) || url.hostname === 'cdn.jsdelivr.net';
  if (!statis) return;
  // stale-while-revalidate: pakai cache dulu, perbarui di belakang
  e.respondWith(caches.open(CACHE).then(async c => {
    const cached = await c.match(req);
    const net = fetch(req).then(res => {
      if (res.ok || res.type === 'opaque') c.put(req, res.clone());
      return res;
    }).catch(() => cached);
    return cached || net;
  }));
});
