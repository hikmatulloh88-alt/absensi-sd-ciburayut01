const CACHE_NAME = 'sicibu-static-v2';
const BASE_PATH = '/absensi_sd/';
const OFFLINE_URL = '/absensi_sd/offline.html';
const PRECACHE_URLS = [
  OFFLINE_URL,
  '/absensi_sd/assets/img/pwa-icon-192.png?v=2',
  '/absensi_sd/assets/img/logo_sicibu_icon.png'
];

self.addEventListener('install', function (event) {
  event.waitUntil(
    caches.open(CACHE_NAME).then(function (cache) {
      return Promise.all(
        PRECACHE_URLS.map(function (url) {
          return cache.add(url).catch(function () { return null; });
        })
      );
    }).then(function () {
      return self.skipWaiting();
    })
  );
});

self.addEventListener('activate', function (event) {
  event.waitUntil(
    caches.keys().then(function (keys) {
      return Promise.all(
        keys.map(function (key) {
          if (key.indexOf('sicibu-') === 0 && key !== CACHE_NAME) {
            return caches.delete(key);
          }
          return Promise.resolve();
        })
      );
    }).then(function () {
      return self.clients.claim();
    })
  );
});

self.addEventListener('fetch', function (event) {
  const req = event.request;
  if (req.method !== 'GET') return;

  let url;
  try {
    url = new URL(req.url);
  } catch (e) {
    return;
  }

  if (url.origin !== self.location.origin) return;
  if (url.pathname.indexOf(BASE_PATH) !== 0) return;

  // Dynamic PHP pages & HTML navigation: network-only with friendly offline page fallback
  if (req.mode === 'navigate' || url.pathname.endsWith('.php') || url.pathname === BASE_PATH) {
    event.respondWith(
      fetch(req).catch(function () {
        return caches.match(OFFLINE_URL);
      })
    );
    return;
  }

  // Static assets under /absensi_sd/assets/: network-first with cache fallback
  if (url.pathname.indexOf(BASE_PATH + 'assets/') === 0) {
    event.respondWith(
      fetch(req).then(function (res) {
        if (res && res.ok) {
          const clone = res.clone();
          caches.open(CACHE_NAME).then(function (cache) {
            cache.put(req, clone).catch(function () {});
          });
        }
        return res;
      }).catch(function () {
        return caches.match(req);
      })
    );
  }
});
