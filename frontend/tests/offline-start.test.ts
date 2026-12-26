import { describe, expect, it, vi } from 'vitest';
import { requestBackgroundSync, startSync, syncer } from '../src/offline';
import { SYNC_TAG, SYNCED_MESSAGE } from '../src/sw/handlers';

function workers(registration: unknown = {}) {
  return Object.assign(new EventTarget(), { ready: Promise.resolve(registration) });
}

describe('startSync', () => {
  it('überträgt beim Start und wenn das Netz zurück ist', () => {
    const run = vi.spyOn(syncer, 'run').mockResolvedValue();
    const target = new EventTarget();

    startSync(target as unknown as Window, undefined);
    expect(run).toHaveBeenCalledTimes(1);

    target.dispatchEvent(new Event('online'));
    expect(run).toHaveBeenCalledTimes(2);
    run.mockRestore();
  });

  it('hört ohne Angabe auf das Fenster', () => {
    const run = vi.spyOn(syncer, 'run').mockResolvedValue();

    startSync();
    window.dispatchEvent(new Event('online'));

    expect(run).toHaveBeenCalledTimes(2);
    run.mockRestore();
  });

  it('zeigt nach einer Übertragung im Service Worker den neuen Stand', () => {
    const run = vi.spyOn(syncer, 'run').mockResolvedValue();
    const notify = vi.spyOn(syncer, 'notifyChanged');
    const sw = workers();

    startSync(new EventTarget() as unknown as Window, sw as never);
    sw.dispatchEvent(new MessageEvent('message', { data: { type: 'anderes' } }));
    sw.dispatchEvent(new MessageEvent('message', { data: null }));
    expect(notify).not.toHaveBeenCalled();

    sw.dispatchEvent(new MessageEvent('message', { data: { type: SYNCED_MESSAGE } }));
    expect(notify).toHaveBeenCalledTimes(1);
    run.mockRestore();
    notify.mockRestore();
  });
});

describe('requestBackgroundSync', () => {
  it('meldet die Übertragung beim Browser an, wo es das gibt', async () => {
    const register = vi.fn().mockResolvedValue(undefined);

    await requestBackgroundSync(workers({ sync: { register } }) as never);

    expect(register).toHaveBeenCalledWith(SYNC_TAG);
  });

  it('übergeht Browser ohne Background Sync oder Service Worker', async () => {
    await expect(requestBackgroundSync(workers({}) as never)).resolves.toBeUndefined();
    await expect(requestBackgroundSync(undefined)).resolves.toBeUndefined();
    await expect(requestBackgroundSync()).resolves.toBeUndefined();
  });

  it('übersteht eine Ablehnung', async () => {
    const register = vi.fn().mockRejectedValue(new Error('nicht erlaubt'));

    await expect(
      requestBackgroundSync(workers({ sync: { register } }) as never),
    ).resolves.toBeUndefined();
  });
});
