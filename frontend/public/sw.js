/* Service worker CareHub (PWA) — volontairement prudent :
   - jamais de mise en cache des appels API (/api) ni des pages authentifiées ;
   - seules les ressources statiques (_next/static, images, polices) sont mises en cache ;
   - navigation hors ligne : réponse « hors ligne » plutôt qu'une erreur brute. */
const CACHE = 'carehub-pwa-v1';

self.addEventListener('install', (event) => {
  event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches
      .keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const { request } = event;
  if (request.method !== 'GET') return;

  const url = new URL(request.url);

  // API et pages applicatives : réseau uniquement, jamais de cache
  if (url.pathname.startsWith('/api') || url.pathname.startsWith('/dashboard') ||
      url.pathname.startsWith('/patients') || url.pathname.startsWith('/appointments') ||
      url.pathname.startsWith('/billing')) {
    return;
  }

  // Statiques same-origin : cache d'abord, réseau en réserve (et mise en cache)
  if (url.origin === self.location.origin &&
      (url.pathname.startsWith('/_next/static') || url.pathname.endsWith('.png') || url.pathname.endsWith('.ico'))) {
    event.respondWith(
      caches.match(request).then((hit) => {
        if (hit) return hit;
        return fetch(request).then((res) => {
          if (res.ok) {
            const clone = res.clone();
            caches.open(CACHE).then((c) => c.put(request, clone));
          }
          return res;
        });
      })
    );
    return;
  }

  // Navigations (pages publiques) : réseau d'abord ; hors ligne, page minimale
  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request).catch(
        () =>
          new Response(
            '<!doctype html><html lang="fr"><head><meta charset="utf-8">' +
              '<meta name="viewport" content="width=device-width, initial-scale=1">' +
              '<title>CareHub</title></head><body style="font-family:system-ui;text-align:center;padding:3rem 1rem">' +
              '<h1>CareHub</h1><p>Vous êtes hors ligne. Vérifiez votre connexion puis réessayez.</p></body></html>',
            { headers: { 'Content-Type': 'text/html; charset=utf-8' } }
          )
      )
    );
  }
});
