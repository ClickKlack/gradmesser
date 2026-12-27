import { describe, expect, it, vi } from 'vitest';
import {
  api,
  ApiError,
  createApiClient,
  setUnauthenticatedHandler,
  setUpdatingHandler,
} from '../src/api/client';

const TOKEN = { csrf_name: 'csrf1', csrf_value: 'wert' };

function json(body: unknown, status = 200): Response {
  return new Response(body === null ? '' : JSON.stringify(body), { status });
}

function fetchSequence(...responses: Response[]) {
  const fn = vi.fn<typeof fetch>();
  for (const response of responses) {
    fn.mockResolvedValueOnce(response);
  }
  return fn;
}

function sentBody(fn: ReturnType<typeof fetchSequence>, call: number): unknown {
  const init = fn.mock.calls[call]?.[1];
  return JSON.parse(String(init?.body));
}

describe('createApiClient', () => {
  it('liest mit GET ohne Token', async () => {
    const fetchFn = fetchSequence(json({ ok: true }));

    await expect(createApiClient(fetchFn).request('GET', '/session')).resolves.toEqual({
      ok: true,
    });
    expect(fetchFn).toHaveBeenCalledWith('/api/v1/session', {
      method: 'GET',
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    });
  });

  it('holt einmal ein CSRF-Token und schickt es im Rumpf mit', async () => {
    const fetchFn = fetchSequence(json(TOKEN), json({ a: 1 }), json({ b: 2 }));
    const client = createApiClient(fetchFn);

    await client.request('POST', '/pairing', { code: '12345678' });
    await client.request('DELETE', '/session');

    expect(fetchFn).toHaveBeenCalledTimes(3);
    expect(fetchFn.mock.calls[0]?.[0]).toBe('/api/v1/csrf');
    expect(sentBody(fetchFn, 1)).toEqual({ code: '12345678', ...TOKEN });
    expect(sentBody(fetchFn, 2)).toEqual(TOKEN);
    expect(fetchFn.mock.calls[1]?.[1]?.headers).toEqual({
      Accept: 'application/json',
      'Content-Type': 'application/json',
    });
  });

  it('holt bei abgelaufenem Token ein neues und wiederholt einmal', async () => {
    const fresh = { csrf_name: 'csrf2', csrf_value: 'neu' };
    const fetchFn = fetchSequence(
      json(TOKEN),
      json({ code: 'csrf_failed' }, 403),
      json(fresh),
      json({ ok: true }),
    );

    await expect(createApiClient(fetchFn).request('POST', '/pairing', {})).resolves.toEqual({
      ok: true,
    });
    expect(sentBody(fetchFn, 3)).toEqual(fresh);
  });

  it('wiederholt nur einmal', async () => {
    const fetchFn = fetchSequence(
      json(TOKEN),
      json({ code: 'csrf_failed' }, 403),
      json(TOKEN),
      json({ code: 'csrf_failed' }, 403),
    );

    await expect(createApiClient(fetchFn).request('POST', '/x')).rejects.toMatchObject({
      status: 403,
      code: 'csrf_failed',
    });
    expect(fetchFn).toHaveBeenCalledTimes(4);
  });

  it('meldet Fehler mit Status und Code', async () => {
    const fetchFn = fetchSequence(json(TOKEN), json({ code: 'pairing_code_invalid' }, 422));

    const error = await createApiClient(fetchFn)
      .request('POST', '/pairing', {})
      .catch((caught: unknown) => caught);

    expect(error).toBeInstanceOf(ApiError);
    expect(error).toMatchObject({ status: 422, code: 'pairing_code_invalid' });
  });

  it.each([null, { code: 5 }, 'Text'])('Fehler ohne lesbaren Code: %j', async (body) => {
    await expect(
      createApiClient(fetchSequence(json(body, 500))).request('GET', '/x'),
    ).rejects.toMatchObject({ status: 500, code: null });
  });

  it('liefert null bei leerer Antwort', async () => {
    const fetchFn = fetchSequence(json(TOKEN), new Response(null, { status: 204 }));

    await expect(createApiClient(fetchFn).request('DELETE', '/session')).resolves.toBeNull();
  });

  it('bricht ab, wenn das Token unlesbar ist', async () => {
    const fetchFn = fetchSequence(json({ csrf_name: 1 }));

    await expect(createApiClient(fetchFn).request('POST', '/x')).rejects.toMatchObject({
      code: 'csrf_unavailable',
    });
  });

  it('gibt Netzfehler weiter', async () => {
    const fetchFn = vi.fn<typeof fetch>().mockRejectedValue(new TypeError('offline'));

    await expect(createApiClient(fetchFn).request('POST', '/x')).rejects.toThrow('offline');
  });

  it('nutzt ohne Angabe das globale fetch', async () => {
    const spy = vi.spyOn(globalThis, 'fetch').mockResolvedValue(json({ ok: true }));

    await expect(createApiClient().request('GET', '/session')).resolves.toEqual({ ok: true });
    spy.mockRestore();
  });

  it('meldet, wenn der Server das Gerät nicht mehr kennt', async () => {
    const onUnauthenticated = vi.fn();
    const fetchFn = fetchSequence(json({ code: 'unauthenticated' }, 401));

    await expect(
      createApiClient(fetchFn, onUnauthenticated).request('GET', '/devices'),
    ).rejects.toMatchObject({ status: 401, code: 'unauthenticated' });
    expect(onUnauthenticated).toHaveBeenCalledOnce();
  });

  it.each([
    [json({ code: 'password_invalid' }, 401)],
    [json({ code: 'forbidden' }, 403)],
    [json(null, 500)],
  ])('meldet andere Fehler nicht als Abmeldung', async (response) => {
    const onUnauthenticated = vi.fn();

    await expect(
      createApiClient(fetchSequence(response), onUnauthenticated).request('GET', '/x'),
    ).rejects.toBeInstanceOf(ApiError);
    expect(onUnauthenticated).not.toHaveBeenCalled();
  });

  it('gibt die Abmeldung im gemeinsamen Client an die App weiter', async () => {
    const handler = vi.fn();
    vi.stubGlobal('fetch', fetchSequence(json({ code: 'unauthenticated' }, 401)));
    setUnauthenticatedHandler(handler);

    await expect(api.request('GET', '/devices')).rejects.toBeInstanceOf(ApiError);

    expect(handler).toHaveBeenCalledOnce();
    setUnauthenticatedHandler(() => undefined);
    vi.unstubAllGlobals();
  });
});

describe('download', () => {
  function fileResponse(body: string, disposition: string | null): Response {
    const headers = new Headers({ 'Content-Type': 'text/csv' });
    if (disposition !== null) {
      headers.set('Content-Disposition', disposition);
    }
    return new Response(body, { status: 200, headers });
  }

  it('lädt eine Datei mit GET und liest den Dateinamen', async () => {
    const fetchFn = fetchSequence(
      fileResponse('a;b', 'attachment; filename="Temperaturen_2026.csv"'),
    );

    const file = await createApiClient(fetchFn).download('GET', '/export/csv?from=2026');

    expect(file.fileName).toBe('Temperaturen_2026.csv');
    await expect(file.blob.text()).resolves.toBe('a;b');
    expect(fetchFn).toHaveBeenCalledWith('/api/v1/export/csv?from=2026', {
      method: 'GET',
      credentials: 'same-origin',
      headers: { Accept: '*/*' },
    });
  });

  it('nimmt ohne Dateinamen einen Ersatznamen', async () => {
    const file = await createApiClient(fetchSequence(fileResponse('x', null))).download(
      'GET',
      '/export/json',
    );

    expect(file.fileName).toBe('Gradmesser');
  });

  it('schickt bei POST das CSRF-Token mit und wiederholt bei abgelaufenem Token', async () => {
    const fresh = { csrf_name: 'csrf2', csrf_value: 'neu' };
    const fetchFn = fetchSequence(
      json(TOKEN),
      json({ code: 'csrf_failed' }, 403),
      json(fresh),
      fileResponse('xlsx', 'attachment; filename="Rekorde.xlsx"'),
    );

    const file = await createApiClient(fetchFn).download('POST', '/export/table', { title: 'R' });

    expect(file.fileName).toBe('Rekorde.xlsx');
    expect(sentBody(fetchFn, 1)).toEqual({ title: 'R', ...TOKEN });
    expect(sentBody(fetchFn, 3)).toEqual({ title: 'R', ...fresh });
    expect(fetchFn.mock.calls[3]?.[1]?.headers).toEqual({
      Accept: '*/*',
      'Content-Type': 'application/json',
    });
  });

  it('schickt bei POST ohne Rumpf nur das Token', async () => {
    const fetchFn = fetchSequence(json(TOKEN), fileResponse('x', null));

    await createApiClient(fetchFn).download('POST', '/export/table');

    expect(sentBody(fetchFn, 1)).toEqual(TOKEN);
  });

  it('meldet Fehler der Schnittstelle', async () => {
    const fetchFn = fetchSequence(json({ code: 'invalid_export' }, 422));

    await expect(createApiClient(fetchFn).download('GET', '/export/csv?from=1')).rejects.toEqual(
      new ApiError(422, 'invalid_export', { code: 'invalid_export' }),
    );
  });

  it('gibt andere Fehler beim POST ohne Wiederholung weiter', async () => {
    const fetchFn = fetchSequence(json(TOKEN), json({ code: 'invalid_export' }, 422));

    await expect(
      createApiClient(fetchFn).download('POST', '/export/table', {}),
    ).rejects.toBeInstanceOf(ApiError);
    expect(fetchFn).toHaveBeenCalledTimes(2);
  });
});

describe('Aktualisierung des Servers', () => {
  it('meldet 503 „updating“ und danach den nächsten Erfolg', async () => {
    const onUpdating = vi.fn();
    const fetchFn = fetchSequence(json({ code: 'updating' }, 503), json({ ok: true }));
    const client = createApiClient(fetchFn, undefined, onUpdating);

    await expect(client.request('GET', '/due')).rejects.toEqual(
      new ApiError(503, 'updating', { code: 'updating' }),
    );
    expect(onUpdating).toHaveBeenLastCalledWith(true);
    await client.request('GET', '/due');
    expect(onUpdating).toHaveBeenLastCalledWith(false);
  });

  it('hält andere Serverfehler nicht für eine Aktualisierung', async () => {
    const onUpdating = vi.fn();
    const client = createApiClient(fetchSequence(json({ code: 'x' }, 503)), undefined, onUpdating);

    await expect(client.request('GET', '/due')).rejects.toBeInstanceOf(ApiError);
    expect(onUpdating).not.toHaveBeenCalled();
  });

  it('gibt die Meldung im gemeinsamen Client an die App weiter', async () => {
    const handler = vi.fn();
    setUpdatingHandler(handler);
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => json({ code: 'updating' }, 503)),
    );

    await expect(api.request('GET', '/due')).rejects.toBeInstanceOf(ApiError);

    expect(handler).toHaveBeenCalledWith(true);
    vi.unstubAllGlobals();
    setUpdatingHandler(() => undefined);
  });
});
