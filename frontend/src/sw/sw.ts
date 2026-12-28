/// <reference lib="webworker" />
import { clientsClaim } from 'workbox-core';
import {
  cleanupOutdatedCaches,
  createHandlerBoundToURL,
  precacheAndRoute,
  type PrecacheEntry,
} from 'workbox-precaching';
import { NavigationRoute, registerRoute } from 'workbox-routing';
import { createApiClient } from '../api/client';
import { createOfflineStore } from '../offline/store';
import { createSyncer } from '../offline/sync';
import { deliverAll, handleMessage, handleSync, type SyncEventLike } from './handlers';
import { openNoticeTarget, pushNotice, readPushData } from './push';

/**
 * Service Worker (SPEC 3.2): liefert die gebaute App aus dem Speicher des Geräts.
 *
 * Die Schnittstelle unter /api wird nie zwischengespeichert, für Daten ohne Netz
 * gibt es IndexedDB. Ein neuer Service Worker wartet, bis die App ihn übernimmt
 * (siehe pwa/updater.ts), damit nie alte und neue Dateien gemischt werden.
 */

declare const self: ServiceWorkerGlobalScope & { __WB_MANIFEST: (string | PrecacheEntry)[] };

precacheAndRoute(self.__WB_MANIFEST);
cleanupOutdatedCaches();
registerRoute(
  new NavigationRoute(createHandlerBoundToURL('/index.html'), { denylist: [/^\/api\//] }),
);
clientsClaim();

const store = createOfflineStore();
const syncer = createSyncer(createApiClient(), store);

self.addEventListener('message', (event) =>
  handleMessage(event.data, () => void self.skipWaiting()),
);
self.addEventListener('sync' as keyof ServiceWorkerGlobalScopeEventMap, (event) =>
  handleSync(
    event as unknown as SyncEventLike,
    () => deliverAll(syncer, store),
    () => self.clients.matchAll({ type: 'window' }),
  ),
);

self.addEventListener('push', (event) => {
  event.waitUntil(
    (async () => {
      const notice = await pushNotice(
        readPushData(() => event.data?.json()),
        store,
      );
      if (notice !== null) {
        await self.registration.showNotification(notice.title, {
          body: notice.body,
          tag: notice.tag,
          icon: '/app-icons/icon-192.png',
          badge: '/app-icons/icon-192.png',
          data: { url: notice.url },
        });
      }
    })(),
  );
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const url = (event.notification.data as { url?: unknown } | null)?.url;
  event.waitUntil(
    (async () => {
      const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
      await openNoticeTarget(typeof url === 'string' ? url : '/', windows, (target) =>
        self.clients.openWindow(target),
      );
    })(),
  );
});
