import { describe, expect, it, vi } from 'vitest';
import { cancelPairingCode, createPairingCode, fetchRecorders } from '../src/api/admin';
import { ApiError, type ApiClient } from '../src/api/client';
import { fetchSession, isSession, loginAdmin, logout, redeemPairingCode } from '../src/api/session';

const session = {
  user: { display_name: 'Vater', role: 'recorder' },
  device: { id: 3, label: 'Handy' },
};

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return {
    request:
      result instanceof Error
        ? vi.fn().mockRejectedValue(result)
        : vi.fn().mockResolvedValue(result),
  };
}

describe('Untertitel in der Sitzung', () => {
  it('nimmt einen Untertitel oder null an', () => {
    expect(isSession({ ...session, app: { subtitle: 'Ein Archiv' } })).toBe(true);
    expect(isSession({ ...session, app: { subtitle: null } })).toBe(true);
  });

  it('kommt ohne Angabe eines älteren Servers aus', () => {
    expect(isSession(session)).toBe(true);
  });

  it.each([
    ['Untertitel als Zahl', { subtitle: 1 }],
    ['Untertitel fehlt', {}],
    ['kein Objekt', 'x'],
  ])('verwirft %s', (_label, app) => {
    expect(isSession({ ...session, app })).toBe(false);
  });
});

describe('Sitzung', () => {
  it('liefert die Sitzung', async () => {
    const api = client(session);

    await expect(fetchSession(api)).resolves.toEqual(session);
    expect(api.request).toHaveBeenCalledWith('GET', '/session');
  });

  it('liefert null ohne Anmeldung', async () => {
    await expect(fetchSession(client(new ApiError(401, 'unauthenticated')))).resolves.toBeNull();
  });

  it('gibt andere Fehler weiter', async () => {
    await expect(fetchSession(client(new ApiError(500, null)))).rejects.toThrow('500');
  });

  it('löst einen Code ein', async () => {
    const api = client(session);

    await expect(redeemPairingCode(api, '12345678', 'Handy')).resolves.toEqual(session);
    expect(api.request).toHaveBeenCalledWith('POST', '/pairing', {
      code: '12345678',
      label: 'Handy',
    });
  });

  it('meldet den Admin an und ab', async () => {
    const admin = { ...session, user: { display_name: 'Sohn', role: 'admin' } };
    const api = client(admin);

    await expect(loginAdmin(api, 'geheim', 'Computer')).resolves.toEqual(admin);
    await logout(api);

    expect(api.request).toHaveBeenNthCalledWith(1, 'POST', '/session', {
      password: 'geheim',
      label: 'Computer',
    });
    expect(api.request).toHaveBeenNthCalledWith(2, 'DELETE', '/session');
  });

  it.each([
    null,
    {},
    { ...session, user: { display_name: 'Vater', role: 'gast' } },
    { ...session, device: { id: '3', label: 'Handy' } },
    { user: session.user },
  ])('lehnt unerwartete Antwort ab: %j', async (body) => {
    expect(isSession(body)).toBe(false);
    await expect(redeemPairingCode(client(body), '1', 'Handy')).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });
});

describe('Verwaltung', () => {
  it('listet Benutzer', async () => {
    const api = client({ users: [{ id: 1, display_name: 'Vater' }] });

    await expect(fetchRecorders(api)).resolves.toEqual([{ id: 1, display_name: 'Vater' }]);
    expect(api.request).toHaveBeenCalledWith('GET', '/admin/users');
  });

  it.each([null, {}, { users: [{ id: '1', display_name: 'Vater' }] }, { users: [null] }])(
    'lehnt unerwartete Benutzerliste ab: %j',
    async (body) => {
      await expect(fetchRecorders(client(body))).rejects.toMatchObject({
        code: 'unexpected_response',
      });
    },
  );

  it('erzeugt und verwirft einen Code', async () => {
    const api = client({ id: 7, code: '12345678', expires_in_seconds: 900, expires_at: 'x' });

    await expect(createPairingCode(api, 4)).resolves.toEqual({
      id: 7,
      code: '12345678',
      expires_in_seconds: 900,
    });
    await cancelPairingCode(api, 4);

    expect(api.request).toHaveBeenNthCalledWith(1, 'POST', '/admin/users/4/pairing-code');
    expect(api.request).toHaveBeenNthCalledWith(2, 'DELETE', '/admin/users/4/pairing-code');
  });

  it.each([
    null,
    { id: 1, code: '1234', expires_in_seconds: 900 },
    { id: 1, code: '12345678' },
    { code: '12345678', expires_in_seconds: 900 },
  ])('lehnt unerwarteten Code ab: %j', async (body) => {
    await expect(createPairingCode(client(body), 1)).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });
});
