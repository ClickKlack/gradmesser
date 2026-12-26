/**
 * Zugriff auf die Schnittstelle unter /api/v1.
 *
 * Schreibende Anfragen tragen das CSRF-Token im JSON-Rumpf (SPEC 11). Läuft die
 * Session auf dem Server ab, ist das Token ungültig; dann wird einmal ein neues
 * geholt und die Anfrage wiederholt.
 */

export class ApiError extends Error {
  constructor(
    readonly status: number,
    readonly code: string | null,
  ) {
    super(`Schnittstelle antwortet mit ${status}${code ? ` (${code})` : ''}`);
  }
}

interface CsrfToken {
  csrf_name: string;
  csrf_value: string;
}

export interface ApiClient {
  request(method: string, path: string, body?: Record<string, unknown>): Promise<unknown>;
}

const BASE = '/api/v1';

function isCsrfToken(value: unknown): value is CsrfToken {
  if (typeof value !== 'object' || value === null) {
    return false;
  }
  const record = value as Record<string, unknown>;
  return typeof record.csrf_name === 'string' && typeof record.csrf_value === 'string';
}

async function readJson(response: Response): Promise<unknown> {
  const text = await response.text();
  return text === '' ? null : (JSON.parse(text) as unknown);
}

function errorCode(data: unknown): string | null {
  if (typeof data === 'object' && data !== null && 'code' in data) {
    const code = (data as { code: unknown }).code;
    return typeof code === 'string' ? code : null;
  }
  return null;
}

export function createApiClient(fetchFn: typeof fetch = (...args) => fetch(...args)): ApiClient {
  let token: CsrfToken | null = null;

  async function csrfToken(): Promise<CsrfToken> {
    if (token !== null) {
      return token;
    }
    const data = await send('GET', '/csrf');
    if (!isCsrfToken(data)) {
      throw new ApiError(500, 'csrf_unavailable');
    }
    token = { csrf_name: data.csrf_name, csrf_value: data.csrf_value };
    return token;
  }

  async function send(method: string, path: string, body?: Record<string, unknown>) {
    const response = await fetchFn(BASE + path, {
      method,
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
      },
      ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });
    const data = await readJson(response);
    if (!response.ok) {
      throw new ApiError(response.status, errorCode(data));
    }
    return data;
  }

  async function write(method: string, path: string, body: Record<string, unknown>) {
    return send(method, path, { ...body, ...(await csrfToken()) });
  }

  return {
    async request(method, path, body) {
      if (method === 'GET') {
        return send(method, path);
      }
      try {
        return await write(method, path, body ?? {});
      } catch (error) {
        if (!(error instanceof ApiError) || error.code !== 'csrf_failed') {
          throw error;
        }
        token = null;
        return write(method, path, body ?? {});
      }
    },
  };
}

export const api = createApiClient();
