import { ApiError, type ApiClient } from './client';
import {
  parsePairingCode,
  parsePairingStatus,
  type PairingCode,
  type PairingStatus,
} from './devices';

export interface Recorder {
  id: number;
  display_name: string;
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
  return parsePairingCode(await client.request('POST', `/admin/users/${userId}/pairing-code`));
}

export async function fetchPairingStatus(
  client: ApiClient,
  userId: number,
): Promise<PairingStatus> {
  return parsePairingStatus(await client.request('GET', `/admin/users/${userId}/pairing-code`));
}

export async function cancelPairingCode(client: ApiClient, userId: number): Promise<void> {
  await client.request('DELETE', `/admin/users/${userId}/pairing-code`);
}
