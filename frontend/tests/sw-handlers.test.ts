import { describe, expect, it, vi } from 'vitest';
import { createOfflineStore, type QueuedReading } from '../src/offline/store';
import type { Syncer } from '../src/offline/sync';
import {
  deliverAll,
  handleMessage,
  handleSync,
  SYNC_TAG,
  SYNCED_MESSAGE,
} from '../src/sw/handlers';

function entry(state: QueuedReading['state']): QueuedReading {
  return {
    readingDate: '2026-12-20',
    queuedAt: '2026-12-20T15:45:00.000Z',
    state,
    request: {
      client_uuid: 'a',
      version: null,
      read_on: null,
      reading_time: null,
      current_tenths: 1,
      min_tenths: null,
      max_tenths: null,
      confirmed: false,
    },
  };
}

function syncer(): Syncer {
  return {
    run: vi.fn().mockResolvedValue(undefined),
    subscribe: vi.fn(),
    notifyChanged: vi.fn(),
    submit: vi.fn(),
  };
}

describe('handleMessage', () => {
  it('übernimmt das Update nur auf die Nachricht von workbox-window', () => {
    const skip = vi.fn();

    handleMessage({ type: 'OTHER' }, skip);
    handleMessage(null, skip);
    handleMessage('SKIP_WAITING', skip);
    expect(skip).not.toHaveBeenCalled();

    handleMessage({ type: 'SKIP_WAITING' }, skip);
    expect(skip).toHaveBeenCalledTimes(1);
  });
});

describe('deliverAll', () => {
  it('ist fertig, wenn nichts mehr wartet', async () => {
    const store = createOfflineStore();
    await store.put(entry({ kind: 'conflict', server: null }));
    const sync = syncer();

    await expect(deliverAll(sync, store)).resolves.toBeUndefined();
    expect(sync.run).toHaveBeenCalled();
  });

  it('scheitert, solange noch etwas wartet, damit der Browser es erneut versucht', async () => {
    const store = createOfflineStore();
    await store.put(entry({ kind: 'pending' }));

    await expect(deliverAll(syncer(), store)).rejects.toThrow('Noch nicht alle');
  });
});

describe('handleSync', () => {
  it('überträgt beim eigenen Tag und meldet es offenen Seiten', async () => {
    const client = { postMessage: vi.fn() };
    let work: Promise<unknown> = Promise.resolve();
    const deliver = vi.fn().mockResolvedValue(undefined);

    handleSync({ tag: SYNC_TAG, waitUntil: (promise) => (work = promise) }, deliver, async () => [
      client,
    ]);
    await work;

    expect(deliver).toHaveBeenCalledTimes(1);
    expect(client.postMessage).toHaveBeenCalledWith({ type: SYNCED_MESSAGE });
  });

  it('gibt einen Fehler an den Browser weiter und meldet trotzdem den Stand', async () => {
    const client = { postMessage: vi.fn() };
    let work: Promise<unknown> = Promise.resolve();

    handleSync(
      { tag: SYNC_TAG, waitUntil: (promise) => (work = promise) },
      () => Promise.reject(new Error('offline')),
      async () => [client],
    );

    await expect(work).rejects.toThrow('offline');
    expect(client.postMessage).toHaveBeenCalled();
  });

  it('lässt fremde Tags in Ruhe', () => {
    const waitUntil = vi.fn();
    const deliver = vi.fn();

    handleSync({ tag: 'anderes', waitUntil }, deliver, async () => []);

    expect(waitUntil).not.toHaveBeenCalled();
    expect(deliver).not.toHaveBeenCalled();
  });
});
