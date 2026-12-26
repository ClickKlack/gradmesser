import { ApiError, type ApiClient } from './client';

/** Antwort von GET /settings. */
export interface Settings {
  target_time: string;
}

function isSettings(value: unknown): value is Settings {
  if (typeof value !== 'object' || value === null) {
    return false;
  }
  const time = (value as Record<string, unknown>).target_time;
  return typeof time === 'string' && /^\d{2}:\d{2}$/.test(time);
}

function parse(data: unknown): Settings {
  if (!isSettings(data)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return data;
}

export async function fetchSettings(client: ApiClient): Promise<Settings> {
  return parse(await client.request('GET', '/settings'));
}

export async function saveTargetTime(client: ApiClient, targetTime: string): Promise<Settings> {
  return parse(await client.request('PUT', '/settings/target-time', { target_time: targetTime }));
}
