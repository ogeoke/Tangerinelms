/*
 * Service worker of the Webapp plugin. It sits in the site root because a worker only controls pages below its own folder.
 * Nothing a learner opens is stored on the device: only the "you are offline" page is.
 */
const CACHE = 'webapp-offline-1';
const OFFLINE = 'plugins/Webapp/assets/offline.html';

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(CACHE).then((cache) => cache.add(new Request(OFFLINE, { cache: 'reload' }))).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((key) => key.startsWith('webapp-') && key !== CACHE).map((key) => caches.delete(key))))
      .then(() => self.clients.claim())
  );
});

// whole pages only: files, API calls and course players inside a frame go to the network untouched
self.addEventListener('fetch', (event) => {
  const request = event.request;
  if (request.method === 'GET' && request.mode === 'navigate' && request.destination === 'document') {
    event.respondWith(fetch(request).catch(() => caches.match(OFFLINE).then((page) => page || Response.error())));
  }
});

self.addEventListener('push', (event) => {
  let message = {};
  try { message = event.data.json(); } catch (e) { /* shown with the defaults below */ }
  event.waitUntil(self.registration.showNotification(message.title || 'LMS', {
    body: message.body || 'You have a new notification.',
    icon: 'appLms/index.php?r=lms/webapp/icon&size=192',
    data: { url: message.url || 'appLms/index.php' },
  }));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  event.waitUntil(self.clients.openWindow(new URL(event.notification.data.url, self.registration.scope).href));
});
