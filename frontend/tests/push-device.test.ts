import { afterEach, describe, expect, it, vi } from 'vitest';
import type { ApiClient } from '../src/api/client';
import {
  browserEnvironment,
  disablePush,
  enablePush,
  keyBytes,
  markPushSynced,
  pushSupport,
  pushSynced,
  syncPush,
  type BrowserSubscription,
  type PushEnvironment,
  type PushRegistration,
} from '../src/push-device';

function browserSubscription(json: ReturnType<BrowserSubscription['toJSON']>) {
  return { toJSON: () => json, unsubscribe: vi.fn().mockResolvedValue(true) };
}

const FULL = { endpoint: 'https://push.example.org/x', keys: { p256dh: 'p', auth: 'a' } };

function setup(options: {
  permission?: NotificationPermission | null;
  answer?: NotificationPermission;
  registration?: boolean;
  existing?: ReturnType<typeof browserSubscription> | null;
  created?: ReturnType<typeof browserSubscription>;
  test?: unknown;
}) {
  const created = options.created ?? browserSubscription(FULL);
  const registration: PushRegistration = {
    getSubscription: vi.fn().mockResolvedValue(options.existing ?? null),
    subscribe: vi.fn().mockResolvedValue(created),
  };
  const environment: PushEnvironment = {
    permission: () => (options.permission === undefined ? 'default' : options.permission),
    requestPermission: vi.fn().mockResolvedValue(options.answer ?? 'granted'),
    registration: vi.fn().mockResolvedValue(options.registration === false ? null : registration),
  };
  const request = vi.fn().mockResolvedValue({ subscribed: true, test: options.test ?? 'sent' });
  const client: ApiClient = { request };
  return { environment, registration, request, client, created };
}

describe('Push auf dem Gerät', () => {
  it('meldet die Unterstützung', () => {
    expect(pushSupport(setup({ permission: null }).environment)).toBe('unsupported');
    expect(pushSupport(setup({ permission: 'denied' }).environment)).toBe('denied');
    expect(pushSupport(setup({}).environment)).toBe('default');
  });

  it('wandelt den öffentlichen Schlüssel in Bytes', () => {
    expect([...keyBytes('AQID_-8')]).toEqual([1, 2, 3, 255, 239]);
    expect([...keyBytes('AAAA')]).toEqual([0, 0, 0]);
  });

  it('fragt erst nach dem Antippen, meldet an und schickt die Testnachricht', async () => {
    const { environment, registration, request, client } = setup({});

    await expect(enablePush('AQID', environment, client)).resolves.toEqual({
      kind: 'enabled',
      test: 'sent',
    });

    expect(environment.requestPermission).toHaveBeenCalledOnce();
    const key = vi.mocked(registration.subscribe).mock.calls[0]?.[0] ?? new Uint8Array();
    expect([...key]).toEqual([1, 2, 3]);
    expect(request).toHaveBeenCalledWith('POST', '/push/subscription', { ...FULL, test: true });
  });

  it('nutzt eine vorhandene Anmeldung des Browsers', async () => {
    const existing = browserSubscription(FULL);
    const { environment, registration, client } = setup({ existing, test: 'failed' });

    await expect(enablePush('AQID', environment, client)).resolves.toEqual({
      kind: 'enabled',
      test: 'failed',
    });
    expect(registration.subscribe).not.toHaveBeenCalled();
  });

  it('respektiert eine verweigerte Erlaubnis', async () => {
    const { environment, request, client } = setup({ answer: 'denied' });

    await expect(enablePush('AQID', environment, client)).resolves.toEqual({ kind: 'denied' });
    expect(request).not.toHaveBeenCalled();
  });

  it('meldet fehlenden Service Worker, ohne nach der Erlaubnis zu fragen', async () => {
    const { environment, client } = setup({ registration: false });

    await expect(enablePush('AQID', environment, client)).resolves.toEqual({ kind: 'unavailable' });
    expect(environment.requestPermission).not.toHaveBeenCalled();
  });

  it('lehnt unvollständige Anmeldungen ab', async () => {
    for (const json of [
      {},
      { endpoint: 'https://x' },
      { endpoint: 'https://x', keys: { p256dh: 'p' } },
    ]) {
      const { environment, client } = setup({ created: browserSubscription(json) });
      await expect(enablePush('AQID', environment, client)).rejects.toThrow('Unvollständige');
    }
  });

  it('schaltet aus: erst der Server, dann der Browser', async () => {
    const existing = browserSubscription(FULL);
    const { environment, request, client } = setup({ existing });

    await disablePush(environment, client);

    expect(request).toHaveBeenCalledWith('DELETE', '/push/subscription');
    expect(existing.unsubscribe).toHaveBeenCalledOnce();
  });

  it('schaltet auch ohne Browser-Anmeldung oder Service Worker aus', async () => {
    const withoutSubscription = setup({});
    await disablePush(withoutSubscription.environment, withoutSubscription.client);
    const withoutWorker = setup({ registration: false });
    await disablePush(withoutWorker.environment, withoutWorker.client);

    expect(withoutWorker.request).toHaveBeenCalledWith('DELETE', '/push/subscription');
  });
});

describe('Anbindung an den Browser', () => {
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('meldet fehlende Unterstützung ohne Notification, Service Worker oder PushManager', async () => {
    const environment = browserEnvironment();

    expect(environment.permission()).toBeNull();
    await expect(environment.registration()).resolves.toBeNull();
  });

  it('nutzt Erlaubnis und PushManager des Browsers', async () => {
    const subscription = { toJSON: () => FULL, unsubscribe: vi.fn() };
    const pushManager = {
      getSubscription: vi.fn().mockResolvedValue(subscription),
      subscribe: vi.fn().mockResolvedValue(subscription),
    };
    const getRegistration = vi.fn().mockResolvedValue({ pushManager });
    vi.stubGlobal('Notification', {
      permission: 'granted',
      requestPermission: vi.fn().mockResolvedValue('granted'),
    });
    vi.stubGlobal('PushManager', function PushManager() {});
    Object.defineProperty(navigator, 'serviceWorker', {
      value: { getRegistration },
      configurable: true,
    });

    try {
      const environment = browserEnvironment();
      expect(environment.permission()).toBe('granted');
      await expect(environment.requestPermission()).resolves.toBe('granted');
      const registration = await environment.registration();
      await expect(registration?.getSubscription()).resolves.toBe(subscription);
      const key = new Uint8Array([1]);
      await registration?.subscribe(key);
      expect(pushManager.subscribe).toHaveBeenCalledWith({
        userVisibleOnly: true,
        applicationServerKey: key,
      });

      getRegistration.mockResolvedValue(undefined);
      await expect(environment.registration()).resolves.toBeNull();
    } finally {
      Reflect.deleteProperty(navigator, 'serviceWorker');
    }
  });

  describe('Abgleich beim Öffnen', () => {
    it('gibt eine bestehende Anmeldung ohne Testnachricht an den Server', async () => {
      const { environment, request, client } = setup({ existing: browserSubscription(FULL) });
      request.mockResolvedValue({ subscribed: true, test: null });

      await expect(syncPush(true, environment, client)).resolves.toBe('refreshed');
      expect(request).toHaveBeenCalledWith('POST', '/push/subscription', { ...FULL, test: false });
    });

    it('entfernt die Anmeldung im Browser, wenn der Server sie gelöscht hat', async () => {
      const existing = browserSubscription(FULL);
      const { environment, request, client } = setup({ existing });

      await expect(syncPush(false, environment, client)).resolves.toBe('lost');
      expect(existing.unsubscribe).toHaveBeenCalledOnce();
      expect(request).not.toHaveBeenCalled();
    });

    it('meldet ab, wenn der Browser seine Anmeldung verloren hat', async () => {
      const { environment, request, client } = setup({});

      await expect(syncPush(true, environment, client)).resolves.toBe('lost');
      expect(request).toHaveBeenCalledWith('DELETE', '/push/subscription');
    });

    it('lässt ausgeschaltete Erinnerungen und fehlenden Service Worker in Ruhe', async () => {
      const off = setup({});
      await expect(syncPush(false, off.environment, off.client)).resolves.toBe('none');
      expect(off.request).not.toHaveBeenCalled();

      const noWorker = setup({ registration: false });
      await expect(syncPush(false, noWorker.environment, noWorker.client)).resolves.toBe('none');
    });

    it('merkt sich den Abgleich für dieses Öffnen', () => {
      sessionStorage.clear();
      expect(pushSynced()).toBe(false);
      markPushSynced();
      expect(pushSynced()).toBe(true);
      sessionStorage.clear();
    });
  });
});
