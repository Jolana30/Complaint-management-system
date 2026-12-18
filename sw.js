const CACHE_NAME = 'ambo-cms-shell-v55';

const APP_ASSETS = [
  './',
  './index.html',
  './login.html',
  './track_complaint.html',
  './student_dashboard.html',
  './student_conduct.html',
  './submit_complaint.html',
  './my_complaints.html',
  './complaint_details.html',
  './submission_guide.html',
  './teacher_dashboard.html',
  './teacher_respond.html',
  './admin_dashboard.html',
  './admin_all_complaints.html',
  './admin_assign.html',
  './admin_confirm.html',
  './admin_escalate.html',
  './committee_dashboard.html',
  './committee_decision.html',
  './committee_complaint_details.html',
  './council_resolution.html',
  './roster.html',
  './sysadmin_dashboard.html',
  './assets/css/style.css',
  './assets/css/nav.css',
  './assets/js/app.js',
  './assets/images/logo.png',
  './assets/images/logo.jpg',
  './assets/images/icon-192.png',
  './assets/images/icon-512.png',
  './assets/images/apple-touch-icon.png',
  './assets/images/favicon-32.png',
  './manifest.json'
];

self.addEventListener('install', (event) => {
  self.skipWaiting();
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => {
      console.log('[ServiceWorker] Pre-caching offline app shell');
      return cache.addAll(APP_ASSETS);
    })
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keyList) => {
      return Promise.all(
        keyList.map((key) => {
          if (key !== CACHE_NAME) {
            console.log('[ServiceWorker] Removing old cache', key);
            return caches.delete(key);
          }
        })
      );
    }).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  if (event.request.method !== 'GET') return;
  const reqUrl = new URL(event.request.url);
  if (reqUrl.pathname.startsWith('/api/')) return;

  const isFreshFirst = event.request.mode === 'navigate'
    || (event.request.headers.get('accept') && event.request.headers.get('accept').includes('text/html'))
    || /\.(?:js|css)$/i.test(reqUrl.pathname);

  if (isFreshFirst) {
    event.respondWith(
      fetch(event.request)
        .then((networkResponse) => {
          if (networkResponse && networkResponse.status === 200) {
            const copy = networkResponse.clone();
            caches.open(CACHE_NAME).then((cache) => cache.put(event.request, copy));
          }
          return networkResponse;
        })
        .catch(() => {
          return caches.match(event.request).then((cached) => {
            if (cached) return cached;
            if (event.request.mode === 'navigate') return caches.match('./index.html');
            return undefined;
          });
        })
    );
    return;
  }

  event.respondWith(
    caches.match(event.request).then((cachedResponse) => {
      const fetchPromise = fetch(event.request).then((networkResponse) => {
        if (networkResponse && networkResponse.status === 200) {
          const responseToCache = networkResponse.clone();
          caches.open(CACHE_NAME).then((cache) => {
            cache.put(event.request, responseToCache);
          });
        }
        return networkResponse;
      }).catch(() => cachedResponse);

      return cachedResponse || fetchPromise;
    })
  );
});
