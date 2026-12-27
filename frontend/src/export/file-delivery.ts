import type { DownloadedFile } from '../api/client';

/** Was die Auslieferung vom Browser braucht; im Test ersetzbar. */
export interface DeliveryEnvironment {
  navigator: Pick<Navigator, 'share' | 'canShare'>;
  document: Document;
  matchMedia: (query: string) => { matches: boolean };
  createObjectURL: (blob: Blob) => string;
  revokeObjectURL: (url: string) => void;
}

function browserEnvironment(): DeliveryEnvironment {
  return {
    navigator,
    document,
    matchMedia: (query) => window.matchMedia(query),
    createObjectURL: (blob) => URL.createObjectURL(blob),
    revokeObjectURL: (url) => URL.revokeObjectURL(url),
  };
}

/** Handy: Bedienung mit dem Finger. Ein PC mit Touchscreen hat meist trotzdem eine Maus. */
const TOUCH_DEVICE = '(pointer: coarse)';
/** So lange bleibt die Datei im Speicher; manche Browser lesen sie nach dem Klick noch. */
export const REVOKE_DELAY = 60_000;

function isAbort(error: unknown): boolean {
  return error instanceof DOMException && error.name === 'AbortError';
}

function save(file: DownloadedFile, environment: DeliveryEnvironment): void {
  const url = environment.createObjectURL(file.blob);
  const link = environment.document.createElement('a');
  link.href = url;
  link.download = file.fileName;
  link.rel = 'noopener';
  environment.document.body.append(link);
  link.click();
  link.remove();
  setTimeout(() => environment.revokeObjectURL(url), REVOKE_DELAY);
}

/**
 * Auf dem Handy öffnet ein Export den Teilen-Dialog, sonst den Download (SPEC 8).
 * Bricht der Nutzer das Teilen ab, passiert nichts weiter.
 */
export async function deliverFile(
  file: DownloadedFile,
  environment: DeliveryEnvironment = browserEnvironment(),
): Promise<void> {
  const shareable = new File([file.blob], file.fileName, { type: file.blob.type });
  const { navigator: nav } = environment;
  if (
    environment.matchMedia(TOUCH_DEVICE).matches &&
    typeof nav.share === 'function' &&
    typeof nav.canShare === 'function' &&
    nav.canShare({ files: [shareable] })
  ) {
    try {
      await nav.share({ files: [shareable], title: file.fileName });
      return;
    } catch (error) {
      if (isAbort(error)) {
        return;
      }
    }
  }
  save(file, environment);
}
