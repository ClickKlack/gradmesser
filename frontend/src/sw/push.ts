import { t } from '../i18n';
import type { OfflineStore } from '../offline/store';

/**
 * Anzeige einer Push-Nachricht (SPEC 5.7). Der Server schickt nur Art und
 * Stichtag; den Text wählt der Service Worker, weil nur er weiß, ob die Werte
 * schon auf dem Gerät liegen und bloß noch nicht übertragen sind.
 */

export interface PushNotice {
  title: string;
  body: string;
  /** Ziel beim Antippen */
  url: string;
  /** Gleiche Nachrichten ersetzen sich, statt sich zu stapeln. */
  tag: string;
}

interface PushPayload {
  kind: 'test' | 'before' | 'after';
  readingDate: string | null;
  leadMinutes: number | null;
}

function parse(data: unknown): PushPayload | null {
  if (typeof data !== 'object' || data === null) {
    return null;
  }
  const record = data as Record<string, unknown>;
  const kind = record.kind;
  const date = record.reading_date;
  const lead = record.lead_minutes;
  if (kind !== 'test' && kind !== 'before' && kind !== 'after') {
    return null;
  }
  const readingDate = typeof date === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(date) ? date : null;
  if (kind !== 'test' && readingDate === null) {
    return null;
  }
  return { kind, readingDate, leadMinutes: typeof lead === 'number' ? lead : null };
}

/** Kaputter Inhalt zeigt keine Nachricht, statt den Service Worker abzubrechen. */
export function readPushData(read: () => unknown): unknown {
  try {
    return read() ?? null;
  } catch {
    return null;
  }
}

export async function pushNotice(data: unknown, store: OfflineStore): Promise<PushNotice | null> {
  const payload = parse(data);
  if (payload === null) {
    return null;
  }
  const title = t('appName');
  if (payload.kind === 'test' || payload.readingDate === null) {
    return { title, body: t('pushTest'), url: '/', tag: 'gradmesser-test' };
  }
  const tag = `gradmesser-${payload.readingDate}`;
  if ((await store.get(payload.readingDate)) !== undefined) {
    return { title, body: t('pushPending'), url: '/', tag };
  }
  const body =
    payload.kind === 'after'
      ? t('pushAfter')
      : payload.leadMinutes === null
        ? t('pushBeforeSoon')
        : t('pushBefore', { minutes: String(payload.leadMinutes) });
  return { title, body, url: `/capture/${payload.readingDate}`, tag };
}

export interface WindowClientLike {
  url: string;
  focus(): Promise<unknown>;
  navigate(url: string): Promise<unknown>;
}

/**
 * Antippen öffnet die Eingabe für den Stichtag. Ist die App schon offen, wird
 * dieses Fenster benutzt statt ein zweites zu öffnen.
 */
export async function openNoticeTarget(
  url: string,
  clients: readonly WindowClientLike[],
  openWindow: (url: string) => Promise<unknown>,
): Promise<void> {
  const client = clients[0];
  if (client === undefined) {
    await openWindow(url);
    return;
  }
  await client.navigate(url);
  await client.focus();
}
