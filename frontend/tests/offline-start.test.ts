import { describe, expect, it, vi } from 'vitest';
import { startSync, syncer } from '../src/offline';

describe('startSync', () => {
  it('überträgt beim Start und wenn das Netz zurück ist', () => {
    const run = vi.spyOn(syncer, 'run').mockResolvedValue();
    const target = new EventTarget();

    startSync(target as unknown as Window);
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
});
