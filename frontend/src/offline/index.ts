import { api } from '../api/client';
import { SYNC_TAG, SYNCED_MESSAGE } from '../sw/handlers';
import { createOfflineStore } from './store';
import { createSyncer } from './sync';

/** Nur der Teil von Background Sync, den die App nutzt. Nicht jeder Browser kennt ihn. */
interface SyncRegistration {
  sync?: { register(tag: string): Promise<void> };
}

type ServiceWorkers = Pick<ServiceWorkerContainer, 'addEventListener'> & {
  ready: Promise<SyncRegistration>;
};

function serviceWorkers(): ServiceWorkers | undefined {
  return typeof navigator !== 'undefined' && 'serviceWorker' in navigator
    ? (navigator.serviceWorker as unknown as ServiceWorkers)
    : undefined;
}

/**
 * Bittet den Browser, die Warteschlange zu übertragen, sobald Netz da ist, auch
 * wenn die App dann geschlossen ist. Wo es das nicht gibt, bleibt es beim
 * Übertragen beim nächsten Öffnen.
 */
export async function requestBackgroundSync(workers = serviceWorkers()): Promise<void> {
  try {
    const registration = await workers?.ready;
    await registration?.sync?.register(SYNC_TAG);
  } catch {
    // Abgelehnt oder nicht erlaubt: Die anderen Wege übertragen trotzdem.
  }
}

/** Gemeinsame Warteschlange der App. */
export const offlineStore = createOfflineStore();
export const syncer = createSyncer(api, offlineStore, () => void requestBackgroundSync());

/**
 * Überträgt beim Start und sobald das Netz zurück ist (SPEC 5.6). Nach dem
 * Speichern sendet die Erfassung selbst.
 */
export function startSync(
  target: Pick<Window, 'addEventListener'> = window,
  workers = serviceWorkers(),
): void {
  target.addEventListener('online', () => void syncer.run());
  workers?.addEventListener('message', (event: MessageEvent) => {
    if ((event.data as { type?: unknown } | null)?.type === SYNCED_MESSAGE) {
      syncer.notifyChanged();
    }
  });
  void syncer.run();
}
