import { ref } from 'vue';
import { ApiError } from './api/client';
import type { TextKey } from './locales/de';

/**
 * Hinweis während eines Deployments (SPEC 13.7). Die Schnittstelle meldet ihn
 * mit 503 „updating“; ob er vorbei ist, zeigt der nächste erfolgreiche Aufruf
 * oder die Statusseite, die auch während des Deployments antwortet.
 */
export const updating = ref(false);

/** Abstand der Nachfrage, solange aktualisiert wird. */
export const UPDATE_CHECK_DELAY = 30_000;

export interface UpdatingWatch {
  mark(active: boolean): void;
}

export function watchUpdating(
  checkStatus: () => Promise<{ updating: boolean }>,
  schedule: (callback: () => void, delay: number) => unknown = (callback, delay) =>
    setTimeout(callback, delay),
): UpdatingWatch {
  let checking = false;

  function check(): void {
    schedule(async () => {
      try {
        const status = await checkStatus();
        if (!status.updating) {
          updating.value = false;
        }
      } catch {
        // Ohne Netz bleibt der Hinweis; der nächste Versuch klärt es.
      }
      if (updating.value) {
        check();
      } else {
        checking = false;
      }
    }, UPDATE_CHECK_DELAY);
  }

  return {
    mark(active) {
      updating.value = active;
      if (active && !checking) {
        checking = true;
        check();
      }
    },
  };
}

/**
 * Text für einen fehlgeschlagenen Aufruf, den jemand selbst ausgelöst hat:
 * Während eines Deployments soll klar sein, dass nichts gespeichert wurde und
 * ein neuer Versuch gleich klappt.
 */
export function failureKey(error: unknown): TextKey {
  return error instanceof ApiError && error.code === 'updating'
    ? 'updatingRetry'
    : 'connectionFailed';
}

/** Ein Ladefehler während eines Deployments ist schon durch den Hinweis der App erklärt. */
export function hiddenWhileUpdating(key: TextKey): boolean {
  return updating.value && key === 'connectionFailed';
}
