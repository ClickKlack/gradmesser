import { createApp } from 'vue';
import '@fontsource/source-sans-3/latin-400.css';
import '@fontsource/source-sans-3/latin-700.css';
import './styles/tokens.css';
import './styles/base.css';
import './styles/components.css';
import { Workbox } from 'workbox-window';
import App from './App.vue';
import { setUnauthenticatedHandler, setUpdatingHandler } from './api/client';
import { fetchStatus } from './api/status';
import { BUILD_ID } from './build-id';
import { startSync } from './offline';
import { connectUpdater, createUpdater, isBusyRoute, type UpdateSource } from './pwa/updater';
import { router } from './router';
import { handleSignedOut } from './signed-out';
import { watchUpdating } from './updating';

setUnauthenticatedHandler(() => handleSignedOut(router));
const updatingWatch = watchUpdating(() => fetchStatus());
setUpdatingHandler((active) => updatingWatch.mark(active));
createApp(App).use(router).mount('#app');
startSync();

// Der Service Worker läuft nur im gebauten Stand, der Entwicklungsserver lädt selbst neu.
const workbox = import.meta.env.PROD && 'serviceWorker' in navigator ? new Workbox('/sw.js') : null;
connectUpdater(
  createUpdater({
    source: workbox as UpdateSource | null,
    buildId: BUILD_ID,
    fetchStatus: () => fetchStatus(),
    isBusy: () => isBusyRoute(router.currentRoute.value.path),
    reload: () => window.location.reload(),
    report: (message, error) => console.error(message, ...(error === undefined ? [] : [error])),
    storage: sessionStorage,
  }),
  router,
);
