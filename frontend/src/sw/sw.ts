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
