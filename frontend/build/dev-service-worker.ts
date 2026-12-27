import type { Connect, Plugin } from 'vite';

/**
 * Ersatz für /sw.js im Entwicklungsserver: meldet sich ab, leert seine Caches und
 * lädt offene Seiten neu.
 *
 * Nötig, weil `bin/dev-server --preview` auf demselben Port läuft. Ein dort
 * registrierter Service Worker bliebe sonst im Entwicklungsbetrieb aktiv und
 * lieferte den gebauten Stand aus seinem Cache statt des aktuellen Codes. Der
 * Browser prüft /sw.js bei jedem Seitenaufruf auf Änderungen und übernimmt dann
 * diesen Ersatz.
 */
export const RESET_SCRIPT = `self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => {
  event.waitUntil(
    (async () => {
      const keys = await caches.keys();
      await Promise.all(keys.map((key) => caches.delete(key)));
      await self.registration.unregister();
      const windows = await self.clients.matchAll({ type: 'window' });
      windows.forEach((client) => client.navigate(client.url));
    })(),
  );
});
`;

const SW_PATH = '/sw.js';

/** Liefert unter /sw.js den Ersatz statt des gebauten Service Workers aus public/. */
export const resetServiceWorker: Connect.NextHandleFunction = (request, response, next) => {
  const path = (request.url ?? '').split('?')[0];
  if (path !== SW_PATH) {
    next();
    return;
  }
  response.setHeader('Content-Type', 'text/javascript; charset=utf-8');
  response.setHeader('Cache-Control', 'no-store');
  response.end(RESET_SCRIPT);
};

export function devServiceWorkerPlugin(): Plugin {
  return {
    name: 'gradmesser-dev-service-worker',
    apply: 'serve',
    configureServer(server) {
      server.middlewares.use(resetServiceWorker);
    },
  };
}
