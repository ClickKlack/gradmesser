import { afterEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '../src/api/client';
import {
  failureKey,
  hiddenWhileUpdating,
  UPDATE_CHECK_DELAY,
  updating,
  watchUpdating,
} from '../src/updating';

function scheduler() {
  const pending: { callback: () => void; delay: number }[] = [];
  return {
    pending,
    schedule: (callback: () => void, delay: number) => pending.push({ callback, delay }),
    async runNext() {
      const next = pending.shift();
      next?.callback();
      await vi.waitFor(() => undefined);
      await Promise.resolve();
      await Promise.resolve();
    },
  };
}

describe('watchUpdating', () => {
  afterEach(() => {
    updating.value = false;
  });

  it('zeigt den Hinweis und fragt nach, bis das Deployment vorbei ist', async () => {
    const timer = scheduler();
    const checkStatus = vi
      .fn()
      .mockResolvedValueOnce({ updating: true })
      .mockRejectedValueOnce(new Error('offline'))
      .mockResolvedValueOnce({ updating: false });
    const watch = watchUpdating(checkStatus, timer.schedule);

    watch.mark(true);
    watch.mark(true);

    expect(updating.value).toBe(true);
    expect(timer.pending).toHaveLength(1);
    expect(timer.pending[0]?.delay).toBe(UPDATE_CHECK_DELAY);
    await timer.runNext();
    expect(updating.value).toBe(true);
    await timer.runNext();
    expect(updating.value).toBe(true);
    await timer.runNext();
    expect(updating.value).toBe(false);
    expect(timer.pending).toHaveLength(0);
    expect(checkStatus).toHaveBeenCalledTimes(3);
  });

  it('hört auf nachzufragen, wenn ein Aufruf wieder gelingt', async () => {
    const timer = scheduler();
    const checkStatus = vi.fn().mockResolvedValue({ updating: true });
    const watch = watchUpdating(checkStatus, timer.schedule);

    watch.mark(true);
    watch.mark(false);
    await timer.runNext();

    expect(updating.value).toBe(false);
    expect(timer.pending).toHaveLength(0);
    watch.mark(true);
    expect(timer.pending).toHaveLength(1);
  });

  it('nutzt ohne Angabe den Timer des Browsers', () => {
    vi.useFakeTimers();
    const checkStatus = vi.fn().mockResolvedValue({ updating: false });

    watchUpdating(checkStatus).mark(true);
    vi.advanceTimersByTime(UPDATE_CHECK_DELAY);

    expect(checkStatus).toHaveBeenCalled();
    vi.useRealTimers();
  });
});

describe('Meldungen bei Fehlern', () => {
  afterEach(() => {
    updating.value = false;
  });

  it('nennt bei 503 „updating“ den baldigen neuen Versuch', () => {
    expect(failureKey(new ApiError(503, 'updating'))).toBe('updatingRetry');
    expect(failureKey(new ApiError(503, 'server_error'))).toBe('connectionFailed');
    expect(failureKey(new TypeError('offline'))).toBe('connectionFailed');
  });

  it('blendet nur „keine Verbindung“ während einer Aktualisierung aus', () => {
    expect(hiddenWhileUpdating('connectionFailed')).toBe(false);

    updating.value = true;

    expect(hiddenWhileUpdating('connectionFailed')).toBe(true);
    expect(hiddenWhileUpdating('updatingRetry')).toBe(false);
    expect(hiddenWhileUpdating('targetTimeInvalid')).toBe(false);
  });
});
