import { ApiError, type ApiClient } from './client';

export type Role = 'recorder' | 'admin';

/** Wer auf diesem Gerät angemeldet ist. */
export interface Session {
  user: { display_name: string; role: Role };
  device: { id: number; label: string };
  /** Fehlt bei älteren Servern, solange nach einem Update noch beide Stände laufen. */
  app?: { subtitle: string | null };
}

function isApp(value: unknown): boolean {
  if (value === undefined) {
    return true;
  }
  if (typeof value !== 'object' || value === null) {
    return false;
  }
  const { subtitle } = value as Record<string, unknown>;
  return subtitle === null || typeof subtitle === 'string';
}

export function isSession(value: unknown): value is Session {
  if (typeof value !== 'object' || value === null) {
    return false;
  }
  const { user, device, app } = value as Record<string, Record<string, unknown> | undefined>;
  return (
    isApp(app) &&
    typeof user?.display_name === 'string' &&
    (user.role === 'recorder' || user.role === 'admin') &&
    typeof device?.id === 'number' &&
    typeof device.label === 'string'
  );
}

function expectSession(data: unknown): Session {
  if (!isSession(data)) {
    throw new ApiError(500, 'unexpected_response');
  }
  return data;
}

/** Liefert null, wenn dieses Gerät nicht angemeldet ist. */
export async function fetchSession(client: ApiClient): Promise<Session | null> {
  try {
    return expectSession(await client.request('GET', '/session'));
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) {
      return null;
    }
    throw error;
  }
}

export async function redeemPairingCode(
  client: ApiClient,
  code: string,
  label: string,
): Promise<Session> {
  return expectSession(await client.request('POST', '/pairing', { code, label }));
}

export async function loginAdmin(
  client: ApiClient,
  password: string,
  label: string,
): Promise<Session> {
  return expectSession(await client.request('POST', '/session', { password, label }));
}

export async function logout(client: ApiClient): Promise<void> {
  await client.request('DELETE', '/session');
}
