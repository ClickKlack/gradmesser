import type { Session } from './api/session';
import { t } from './i18n';

const KEY = 'gradmesser.subtitle';

/**
 * Merkt sich den Untertitel aus der Sitzung, damit der App-Kopf auch offline
 * stimmt. Ohne Sitzung oder ohne Angabe des Servers bleibt der gemerkte Wert.
 */
export function rememberSubtitle(session: Session | null, storage: Storage = localStorage): void {
  const subtitle = session?.app?.subtitle;
  if (subtitle === undefined) {
    return;
  }
  if (subtitle === null) {
    storage.removeItem(KEY);
  } else {
    storage.setItem(KEY, subtitle);
  }
}

/** Untertitel aus der Konfiguration, sonst der gemerkte, sonst der Standard. */
export function appSubtitle(session: Session | null, storage: Storage = localStorage): string {
  const subtitle = session?.app?.subtitle;
  if (typeof subtitle === 'string') {
    return subtitle;
  }
  if (subtitle === null) {
    return t('appSubtitle');
  }
  return storage.getItem(KEY) ?? t('appSubtitle');
}
