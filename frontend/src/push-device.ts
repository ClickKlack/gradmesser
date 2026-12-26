import { api, type ApiClient } from './api/client';
import {
  subscribePush,
  unsubscribePush,
  type SubscriptionData,
  type TestPushResult,
} from './api/push';

/**
 * Push auf diesem Gerät (SPEC 5.7). Die Erlaubnis wird nur nach Antippen von
 * „Erinnerung einschalten“ abgefragt, nie beim Start.
 */

export type PushSupport = 'unsupported' | 'default' | 'granted' | 'denied';

export type EnableResult =
  { kind: 'enabled'; test: TestPushResult } | { kind: 'denied' } | { kind: 'unavailable' };

/** Browserteile als Abhängigkeit, damit die Logik im Unittest läuft. */
export interface PushEnvironment {
  permission(): NotificationPermission | null;
  requestPermission(): Promise<NotificationPermission>;
  registration(): Promise<PushRegistration | null>;
}

export interface PushRegistration {
  getSubscription(): Promise<BrowserSubscription | null>;
  subscribe(applicationServerKey: Uint8Array<ArrayBuffer>): Promise<BrowserSubscription>;
}

export interface BrowserSubscription {
  toJSON(): { endpoint?: string; keys?: Record<string, string> };
  unsubscribe(): Promise<boolean>;
}

export function browserEnvironment(): PushEnvironment {
  const supported =
    typeof window !== 'undefined' &&
    'Notification' in window &&
    'serviceWorker' in navigator &&
    'PushManager' in window;
  return {
    permission: () => (supported ? Notification.permission : null),
    requestPermission: () => Notification.requestPermission(),
    async registration() {
      // Ohne laufenden Service Worker (etwa im Entwicklungsserver) gibt es kein Push.
      const registration = supported ? await navigator.serviceWorker.getRegistration() : undefined;
      if (registration === undefined) {
        return null;
      }
      return {
        getSubscription: () => registration.pushManager.getSubscription(),
        subscribe: (key) =>
          registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key }),
      };
    },
  };
}

export function pushSupport(environment: PushEnvironment = browserEnvironment()): PushSupport {
  return environment.permission() ?? 'unsupported';
}

/** Base64url wie im öffentlichen VAPID-Schlüssel in Bytes für den Browser. */
export function keyBytes(base64Url: string): Uint8Array<ArrayBuffer> {
  const base64 = base64Url.replace(/-/g, '+').replace(/_/g, '/');
  const binary = atob(base64 + '='.repeat((4 - (base64.length % 4)) % 4));
  const bytes = new Uint8Array(new ArrayBuffer(binary.length));
  for (let index = 0; index < binary.length; index++) {
    bytes[index] = binary.charCodeAt(index);
  }
  return bytes;
}

function subscriptionData(subscription: BrowserSubscription): SubscriptionData {
  const json = subscription.toJSON();
  const p256dh = json.keys?.p256dh;
  const auth = json.keys?.auth;
  if (json.endpoint === undefined || p256dh === undefined || auth === undefined) {
    throw new Error('Unvollständige Push-Anmeldung');
  }
  return { endpoint: json.endpoint, keys: { p256dh, auth } };
}

export async function enablePush(
  publicKey: string,
  environment: PushEnvironment = browserEnvironment(),
  client: ApiClient = api,
): Promise<EnableResult> {
  const registration = await environment.registration();
  if (registration === null) {
    return { kind: 'unavailable' };
  }
  if ((await environment.requestPermission()) !== 'granted') {
    return { kind: 'denied' };
  }
  const subscription =
    (await registration.getSubscription()) ?? (await registration.subscribe(keyBytes(publicKey)));
  const test = await subscribePush(client, subscriptionData(subscription), true);
  return { kind: 'enabled', test };
}

export async function disablePush(
  environment: PushEnvironment = browserEnvironment(),
  client: ApiClient = api,
): Promise<void> {
  await unsubscribePush(client);
  const subscription = await (await environment.registration())?.getSubscription();
  await subscription?.unsubscribe();
}

export type SyncResult = 'refreshed' | 'lost' | 'none';

/**
 * Abgleich beim Öffnen der App, wenn Push erlaubt ist. Hat der Browser seine
 * Anmeldung erneuert, bekommt der Server die neue ohne Testnachricht. Fehlt
 * sie auf einer Seite, etwa weil der Server sie nach 404 oder 410 gelöscht
 * hat, wird auch der Rest entfernt, damit das Einschalten sauber neu beginnt.
 */
export async function syncPush(
  serverSubscribed: boolean,
  environment: PushEnvironment = browserEnvironment(),
  client: ApiClient = api,
): Promise<SyncResult> {
  const registration = await environment.registration();
  const subscription = await registration?.getSubscription();
  if (subscription === undefined || subscription === null) {
    if (!serverSubscribed) {
      return 'none';
    }
    await unsubscribePush(client);
    return 'lost';
  }
  if (!serverSubscribed) {
    await subscription.unsubscribe();
    return 'lost';
  }
  await subscribePush(client, subscriptionData(subscription), false);
  return 'refreshed';
}

const SYNCED_KEY = 'gradmesser-push-synced';

/** Einmal je Öffnen der App abgleichen, nicht bei jedem Wechsel auf die Startseite. */
export function pushSynced(storage: Storage = sessionStorage): boolean {
  return storage.getItem(SYNCED_KEY) === '1';
}

export function markPushSynced(storage: Storage = sessionStorage): void {
  storage.setItem(SYNCED_KEY, '1');
}
