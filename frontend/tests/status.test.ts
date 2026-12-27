import { describe, expect, it, vi } from 'vitest';
import { fetchStatus } from '../src/api/status';

const valid = {
  version: '1.9.0',
  build_date: '2027-03-14',
  commit: 'abc1234',
  repository_url: 'https://example.org/gradmesser',
  updating: false,
};

function respond(body: unknown, status = 200): typeof fetch {
  return vi.fn(async () => new Response(JSON.stringify(body), { status }));
}

describe('fetchStatus', () => {
  it('liefert den Stand des Servers', async () => {
    const fetchFn = respond(valid);

    await expect(fetchStatus(fetchFn)).resolves.toEqual(valid);
    expect(fetchFn).toHaveBeenCalledWith('/api/v1/status', {
      headers: { Accept: 'application/json' },
    });
  });

  it('akzeptiert ein leeres Repository', async () => {
    const body = { ...valid, repository_url: null };

    await expect(fetchStatus(respond(body))).resolves.toEqual(body);
  });

  it('meldet ein laufendes Deployment', async () => {
    await expect(fetchStatus(respond({ ...valid, updating: true }))).resolves.toEqual({
      ...valid,
      updating: true,
    });
  });

  it('versteht ältere Server ohne Angabe zum Deployment', async () => {
    const older: Record<string, unknown> = { ...valid };
    delete older.updating;

    await expect(fetchStatus(respond(older))).resolves.toEqual(valid);
  });

  it('meldet Fehlerstatus', async () => {
    await expect(fetchStatus(respond({}, 503))).rejects.toThrow('503');
  });

  it.each([
    null,
    'Text',
    { version: '1.9.0' },
    { ...valid, commit: 1234567 },
    { ...valid, repository_url: undefined },
    { ...valid, updating: 'ja' },
  ])('lehnt unerwartetes Format ab: %j', async (body) => {
    await expect(fetchStatus(respond(body))).rejects.toThrow('unerwartetes Format');
  });
});
