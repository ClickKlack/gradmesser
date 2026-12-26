import { api } from '../api/client';
import { createOfflineStore } from './store';
import { createSyncer } from './sync';

/** Gemeinsame Warteschlange der App. */
export const offlineStore = createOfflineStore();
export const syncer = createSyncer(api, offlineStore);

/**
 * Überträgt beim Start und sobald das Netz zurück ist (SPEC 5.6). Nach dem
 * Speichern sendet die Erfassung selbst.
 */
export function startSync(target: Pick<Window, 'addEventListener'> = window): void {
  target.addEventListener('online', () => void syncer.run());
  void syncer.run();
}
