/**
 * Zugriff auf die Schnittstelle unter /api/v1.
 *
 * Schreibende Anfragen tragen das CSRF-Token im JSON-Rumpf (SPEC 11). Läuft die
 * Session auf dem Server ab, ist das Token ungültig; dann wird einmal ein neues
 * geholt und die Anfrage wiederholt.
 *
 * Kennt der Server das Gerät nicht mehr (gesperrt, entfernt oder abgelaufen),
 * erfährt die App das über onUnauthenticated und nicht erst beim nächsten Neuladen.
 */

export class ApiError extends Error {
  constructor(
    readonly status: number,
    readonly code: string | null,
    /** Ganzer Rumpf der Fehlerantwort, etwa mit Warnungen oder dem Stand des Servers. */
    readonly data: unknown = null,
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

/** Datei aus einer Antwort der Schnittstelle, etwa ein Export (SPEC 8). */
export interface DownloadedFile {
  blob: Blob;
  fileName: string;
}

export interface FileClient {
  download(method: string, path: string, body?: Record<string, unknown>): Promise<DownloadedFile>;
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

/** Dateiname aus Content-Disposition; die Schnittstelle schreibt ihn immer in Anführungszeichen. */
function fileNameOf(response: Response): string {
  const match = /filename="([^"]+)"/.exec(response.headers.get('Content-Disposition') ?? '');
  return match?.[1] ?? 'Gradmesser';
}

export function createApiClient(
  fetchFn: typeof fetch = (...args) => fetch(...args),
  onUnauthenticated: () => void = () => undefined,
  /** Meldet, ob der Server gerade aktualisiert wird (503 „updating“, SPEC 13.7). */
  onUpdating: (active: boolean) => void = () => undefined,
): ApiClient & FileClient {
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

  async function call(
    method: string,
    path: string,
    body: Record<string, unknown> | undefined,
    accept: string,
  ): Promise<Response> {
    const response = await fetchFn(BASE + path, {
      method,
      credentials: 'same-origin',
      headers: {
        Accept: accept,
        ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
      },
      ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });
    if (!response.ok) {
      const data = await readJson(response);
      const code = errorCode(data);
      if (response.status === 401 && code === 'unauthenticated') {
        onUnauthenticated();
      }
      if (response.status === 503 && code === 'updating') {
        onUpdating(true);
      }
      throw new ApiError(response.status, code, data);
    }
    onUpdating(false);
    return response;
  }

  async function send(method: string, path: string, body?: Record<string, unknown>) {
    return readJson(await call(method, path, body, 'application/json'));
  }

  /**
   * Schreibende Anfrage mit CSRF-Token. Ist es auf dem Server abgelaufen, wird
   * einmal ein neues geholt und die Anfrage wiederholt.
   */
  async function withCsrf<T>(
    body: Record<string, unknown>,
    run: (signed: Record<string, unknown>) => Promise<T>,
  ): Promise<T> {
    try {
      return await run({ ...body, ...(await csrfToken()) });
    } catch (error) {
      if (!(error instanceof ApiError) || error.code !== 'csrf_failed') {
        throw error;
      }
      token = null;
      return run({ ...body, ...(await csrfToken()) });
    }
  }

  async function file(response: Response): Promise<DownloadedFile> {
    return { blob: await response.blob(), fileName: fileNameOf(response) };
  }

  return {
    async request(method, path, body) {
      if (method === 'GET') {
        return send(method, path);
      }
      return withCsrf(body ?? {}, (signed) => send(method, path, signed));
    },
    async download(method, path, body) {
      if (method === 'GET') {
        return file(await call(method, path, undefined, '*/*'));
      }
      return withCsrf(body ?? {}, async (signed) => file(await call(method, path, signed, '*/*')));
    },
  };
}

let unauthenticatedHandler: () => void = () => undefined;

/** Legt fest, was die App tut, wenn der Server das Gerät nicht mehr kennt. */
export function setUnauthenticatedHandler(handler: () => void): void {
  unauthenticatedHandler = handler;
}

let updatingHandler: (active: boolean) => void = () => undefined;

/** Legt fest, wie die App zeigt, dass der Server gerade aktualisiert wird. */
export function setUpdatingHandler(handler: (active: boolean) => void): void {
  updatingHandler = handler;
}

export const api = createApiClient(
  undefined,
  () => unauthenticatedHandler(),
  (active) => updatingHandler(active),
);
