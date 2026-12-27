import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { deliverFile, REVOKE_DELAY, type DeliveryEnvironment } from '../src/export/file-delivery';

const file = { blob: new Blob(['a;b'], { type: 'text/csv' }), fileName: 'Temperaturen_2026.csv' };

function environment(touch: boolean, share?: Partial<DeliveryEnvironment['navigator']>) {
  const clicked: { href: string; download: string }[] = [];
  const env: DeliveryEnvironment = {
    navigator: {
      share: undefined as unknown as Navigator['share'],
      ...share,
    } as DeliveryEnvironment['navigator'],
    document,
    matchMedia: vi.fn(() => ({ matches: touch })),
    createObjectURL: vi.fn(() => 'blob:datei'),
    revokeObjectURL: vi.fn(),
  };
  vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (
    this: HTMLAnchorElement,
  ) {
    clicked.push({ href: this.getAttribute('href') ?? '', download: this.download });
  });
  return { env, clicked };
}

describe('deliverFile', () => {
  beforeEach(() => vi.useFakeTimers());
  afterEach(() => {
    vi.useRealTimers();
    vi.restoreAllMocks();
  });

  it('lädt am PC herunter und gibt die Datei später frei', async () => {
    const share = vi.fn();
    const { env, clicked } = environment(false, { share, canShare: () => true });

    await deliverFile(file, env);

    expect(env.matchMedia).toHaveBeenCalledWith('(pointer: coarse)');
    expect(share).not.toHaveBeenCalled();
    expect(clicked).toEqual([{ href: 'blob:datei', download: 'Temperaturen_2026.csv' }]);
    expect(document.querySelector('a[download]')).toBeNull();
    expect(env.revokeObjectURL).not.toHaveBeenCalled();
    vi.advanceTimersByTime(REVOKE_DELAY);
    expect(env.revokeObjectURL).toHaveBeenCalledWith('blob:datei');
  });

  it('öffnet auf dem Handy den Teilen-Dialog', async () => {
    const share = vi.fn().mockResolvedValue(undefined);
    const { env, clicked } = environment(true, { share, canShare: () => true });

    await deliverFile(file, env);

    const data = share.mock.calls[0]?.[0] as ShareData;
    expect(data.title).toBe('Temperaturen_2026.csv');
    expect(data.files?.[0]?.name).toBe('Temperaturen_2026.csv');
    expect(data.files?.[0]?.type).toBe('text/csv');
    expect(clicked).toEqual([]);
  });

  it('tut nichts weiter, wenn das Teilen abgebrochen wird', async () => {
    const share = vi.fn().mockRejectedValue(new DOMException('abgebrochen', 'AbortError'));
    const { env, clicked } = environment(true, { share, canShare: () => true });

    await deliverFile(file, env);

    expect(clicked).toEqual([]);
  });

  it('lädt herunter, wenn das Teilen scheitert', async () => {
    const share = vi.fn().mockRejectedValue(new DOMException('verboten', 'NotAllowedError'));
    const { env, clicked } = environment(true, { share, canShare: () => true });

    await deliverFile(file, env);

    expect(clicked).toHaveLength(1);
  });

  it('lädt herunter, wenn das Handy keine Dateien teilen kann', async () => {
    const share = vi.fn();
    const withoutFiles = environment(true, { share, canShare: () => false });
    await deliverFile(file, withoutFiles.env);
    expect(withoutFiles.clicked).toHaveLength(1);

    vi.restoreAllMocks();
    const withoutCheck = environment(true, { share });
    await deliverFile(file, withoutCheck.env);
    expect(withoutCheck.clicked).toHaveLength(1);
    expect(share).not.toHaveBeenCalled();
  });

  it('nutzt ohne Angabe den Browser', async () => {
    const createObjectURL = vi.fn(() => 'blob:echt');
    vi.stubGlobal('URL', { createObjectURL, revokeObjectURL: vi.fn() });
    vi.stubGlobal(
      'matchMedia',
      vi.fn(() => ({ matches: false })),
    );
    const click = vi
      .spyOn(HTMLAnchorElement.prototype, 'click')
      .mockImplementation(() => undefined);

    await deliverFile(file);

    expect(createObjectURL).toHaveBeenCalledWith(file.blob);
    expect(click).toHaveBeenCalled();
    vi.unstubAllGlobals();
  });
});
