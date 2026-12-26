import { ApiError, type ApiClient } from './client';

export interface Recorder {
  id: number;
  display_name: string;
}

export interface PairingCode {
  code: string;
  expires_in_seconds: number;
}

function isRecorder(value: unknown): value is Recorder {
  if (typeof value !== 'object' || value === null) {
    return false;
  }
  const record = value as Record<string, unknown>;
  return typeof record.id === 'number' && typeof record.display_name === 'string';
}

export async function fetchRecorders(client: ApiClient): Promise<Recorder[]> {
  const data = (await client.request('GET', '/admin/users')) as { users?: unknown } | null;
  const users = data?.users;
  if (!Array.isArray(users) || !users.every(isRecorder)) {
    throw new ApiError(500, 'unexpected_response');
  }
  return users;
}

export async function createPairingCode(client: ApiClient, userId: number): Promise<PairingCode> {
  const data = (await client.request('POST', `/admin/users/${userId}/pairing-code`)) as Record<
    string,
    unknown
  > | null;
  if (
    typeof data?.code !== 'string' ||
    typeof data.expires_in_seconds !== 'number' ||
    !/^\d{8}$/.test(data.code)
  ) {
    throw new ApiError(500, 'unexpected_response');
  }
  return { code: data.code, expires_in_seconds: data.expires_in_seconds };
}

export async function cancelPairingCode(client: ApiClient, userId: number): Promise<void> {
  await client.request('DELETE', `/admin/users/${userId}/pairing-code`);
}
