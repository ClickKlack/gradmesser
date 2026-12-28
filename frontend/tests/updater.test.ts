import { beforeEach, describe, expect, it, vi } from 'vitest';
import {
  connectUpdater,
  createUpdater,
  isBusyRoute,
  type UpdateSource,
  type UpdaterOptions,
} from '../src/pwa/updater';

type Listener = (event: { isUpdate?: boolean }) => void;
type Guard = (to: { path: string }, from: { path: string }) => void;

function fakeSource() {
  const listeners: Record<string, Listener[]> = {};
  const source = {
    addEventListener: vi.fn((type: string, listener: Listener) => {
      (listeners[type] ??= []).push(listener);
    }),
    register: vi.fn().mockResolvedValue(undefined),
    update: vi.fn().mockResolvedValue(undefined),
    messageSkipWaiting: vi.fn(),
    emit(type: string, event: { isUpdate?: boolean } = {}) {
      listeners[type]?.forEach((listener) => listener(event));
    },
  };
  return source;
}

let busy: boolean;
let source: ReturnType<typeof fakeSource>;
let storage: Map<string, string>;

function options(changes: Partial<UpdaterOptions> = {}): UpdaterOptions {
  return {
    source: source as unknown as UpdateSource,
    buildId: '0.5.0+aaaaaaa',
    fetchStatus: vi.fn().mockResolvedValue({ version: '0.5.0', commit: 'aaaaaaa' }),
    isBusy: () => busy,
    reload: vi.fn(),
    report: vi.fn(),
    storage: {
      getItem: (key) => storage.get(key) ?? null,
      setItem: (key, value) => void storage.set(key, value),
    },
    ...changes,
  };
}

beforeEach(() => {
  busy = false;
  source = fakeSource();
  storage = new Map();
});

describe('createUpdater', () => {
  it('meldet den Service Worker beim Start an', async () => {
    const opts = options();

    await createUpdater(opts).start();

    expect(source.register).toHaveBeenCalledTimes(1);
    expect(source.update).not.toHaveBeenCalled();
    expect(opts.fetchStatus).not.toHaveBeenCalled();
  });

  it('fragt bei jeder Prüfung nach einem neuen Service Worker', async () => {
    const updater = createUpdater(options());

    await updater.check();
    await updater.check();

    expect(source.update).toHaveBeenCalledTimes(2);
  });

  it('übersteht Fehler beim Anmelden und Suchen', async () => {
    source.register.mockRejectedValue(new Error('kaputt'));
    source.update.mockRejectedValue(new Error('offline'));
    const updater = createUpdater(options());

    await expect(updater.start()).resolves.toBeUndefined();
    await expect(updater.check()).resolves.toBeUndefined();
  });

  it('meldet einen Fehler beim Anmelden in der Konsole', async () => {
    const error = new Error('kaputt');
    source.register.mockRejectedValue(error);
    const opts = options();

    await createUpdater(opts).start();

    expect(opts.report).toHaveBeenCalledWith('Service Worker ließ sich nicht anmelden.', error);
  });

  it('meldet fehlendes Netz beim Suchen nach Updates nicht', async () => {
    source.update.mockRejectedValue(new Error('offline'));
    const opts = options();

    await createUpdater(opts).check();

    expect(opts.report).not.toHaveBeenCalled();
  });

  it('meldet eine gescheiterte Installation in der Konsole', () => {
    const opts = options();
    createUpdater(opts);

    source.emit('redundant');

    expect(opts.report).toHaveBeenCalledWith(
      'Service Worker ließ sich nicht installieren. Meist fehlt eine Datei aus seiner ' +
        'Vorab-Liste (404); Einzelheiten in den Entwicklertools unter Service Worker.',
    );
  });

  it('meldet einen abgelösten Service Worker nicht', () => {
    const opts = options();
    createUpdater(opts);

    source.emit('activated');
    source.emit('redundant');

    expect(opts.report).not.toHaveBeenCalled();
  });

  it('übernimmt ein wartendes Update sofort und lädt nach dem Wechsel neu', () => {
    const opts = options();
    createUpdater(opts);

    source.emit('waiting');
    expect(source.messageSkipWaiting).toHaveBeenCalledTimes(1);
    source.emit('waiting');
    expect(source.messageSkipWaiting).toHaveBeenCalledTimes(1);

    source.emit('controlling', { isUpdate: true });
    expect(opts.reload).toHaveBeenCalledTimes(1);
  });

  it('lädt bei der ersten Installation nicht neu', () => {
    const opts = options();
    createUpdater(opts);

    source.emit('controlling', { isUpdate: false });
    source.emit('controlling', {});

    expect(opts.reload).not.toHaveBeenCalled();
  });

  it('wartet während einer Eingabe und übernimmt danach', () => {
    busy = true;
    const opts = options();
    const updater = createUpdater(opts);

    source.emit('waiting');
    updater.idle();
    expect(source.messageSkipWaiting).not.toHaveBeenCalled();

    busy = false;
    updater.idle();
    expect(source.messageSkipWaiting).toHaveBeenCalledTimes(1);
  });

  it('lädt nach einem Wechsel aus einem anderen Tab erst nach der Eingabe neu', () => {
    busy = true;
    const opts = options();
    const updater = createUpdater(opts);

    source.emit('controlling', { isUpdate: true });
    expect(opts.reload).not.toHaveBeenCalled();

    busy = false;
    updater.idle();
    updater.idle();
    expect(opts.reload).toHaveBeenCalledTimes(1);
  });

  it('tut ohne Update beim Verlassen der Erfassung nichts', () => {
    const opts = options();
    createUpdater(opts).idle();

    expect(source.messageSkipWaiting).not.toHaveBeenCalled();
    expect(opts.reload).not.toHaveBeenCalled();
  });

  describe('ohne Service Worker', () => {
    it('lädt bei neuer Version einmal neu', async () => {
      const opts = options({
        source: null,
        fetchStatus: vi.fn().mockResolvedValue({ version: '0.6.0', commit: 'bbbbbbb' }),
      });
      const updater = createUpdater(opts);

      await updater.start();
      await updater.check();

      expect(opts.reload).toHaveBeenCalledTimes(1);
      expect(storage.get('gradmesser.reloadedFor')).toBe('0.6.0+bbbbbbb');
    });

    it('lädt während einer Eingabe nicht neu', async () => {
      busy = true;
      const opts = options({
        source: null,
        fetchStatus: vi.fn().mockResolvedValue({ version: '0.6.0', commit: 'bbbbbbb' }),
      });
      const updater = createUpdater(opts);

      await updater.check();
      updater.idle();

      expect(opts.reload).not.toHaveBeenCalled();
    });

    it('übersteht fehlendes Netz', async () => {
      const opts = options({ source: null, fetchStatus: vi.fn().mockRejectedValue(new Error()) });

      await expect(createUpdater(opts).start()).resolves.toBeUndefined();
      expect(opts.reload).not.toHaveBeenCalled();
    });

    it('lädt bei gleicher Version nicht neu', async () => {
      const opts = options({ source: null });

      await createUpdater(opts).check();

      expect(opts.reload).not.toHaveBeenCalled();
    });
  });
});

describe('isBusyRoute', () => {
  it('gilt nur für die Erfassung', () => {
    expect(isBusyRoute('/capture/2026-12-20')).toBe(true);
    expect(isBusyRoute('/')).toBe(false);
    expect(isBusyRoute('/settings')).toBe(false);
  });
});

describe('connectUpdater', () => {
  it('startet, prüft beim Zurückkehren und meldet Seitenwechsel', () => {
    const updater = { start: vi.fn(), check: vi.fn(), idle: vi.fn() };
    let afterEach: Guard = () => undefined;
    const router = { afterEach: (guard: Guard) => (afterEach = guard) };
    const doc = Object.assign(new EventTarget(), {
      visibilityState: 'hidden' as DocumentVisibilityState,
    });

    connectUpdater(updater, router, doc as unknown as Document);
    expect(updater.start).toHaveBeenCalledTimes(1);

    doc.dispatchEvent(new Event('visibilitychange'));
    expect(updater.check).not.toHaveBeenCalled();
    doc.visibilityState = 'visible';
    doc.dispatchEvent(new Event('visibilitychange'));
    expect(updater.check).toHaveBeenCalledTimes(1);

    afterEach({ path: '/settings' }, { path: '/' });
    expect(updater.idle).toHaveBeenCalledTimes(1);
    expect(updater.check).toHaveBeenCalledTimes(1);
  });

  it('fragt beim Verlassen der Erfassung selbst nach einem Update', () => {
    const updater = { start: vi.fn(), check: vi.fn(), idle: vi.fn() };
    let afterEach: Guard = () => undefined;
    connectUpdater(updater, { afterEach: (guard: Guard) => (afterEach = guard) });

    afterEach({ path: '/capture/2026-12-25' }, { path: '/' });
    afterEach({ path: '/capture/2026-12-20' }, { path: '/capture/2026-12-25' });
    expect(updater.check).not.toHaveBeenCalled();

    afterEach({ path: '/' }, { path: '/capture/2026-12-20' });
    expect(updater.check).toHaveBeenCalledTimes(1);
    expect(updater.idle).toHaveBeenCalledTimes(3);
  });

  it('hört ohne Angabe auf das Dokument', () => {
    const updater = { start: vi.fn(), check: vi.fn(), idle: vi.fn() };

    connectUpdater(updater, { afterEach: vi.fn() });
    Object.defineProperty(document, 'visibilityState', { value: 'visible', configurable: true });
    document.dispatchEvent(new Event('visibilitychange'));

    expect(updater.check).toHaveBeenCalled();
  });
});
