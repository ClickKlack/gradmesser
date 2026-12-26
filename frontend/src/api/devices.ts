import { ApiError, type ApiClient } from './client';
import type { Role } from './session';

export interface DeviceInfo {
  id: number;
  label: string;
  created_at: string;
  last_used_at: string | null;
  current: boolean;
}

export interface AdminDeviceInfo extends DeviceInfo {
  user: { display_name: string; role: Role };
}

export interface PairingCode {
  id: number;
  code: string;
  expires_in_seconds: number;
}

export type PairingState = 'none' | 'pending' | 'used' | 'expired' | 'cancelled';

export interface PairingStatus {
  state: PairingState;
  id: number | null;
  device_label: string | null;
}

const STATES: readonly string[] = ['none', 'pending', 'used', 'expired', 'cancelled'];

function unexpected(): ApiError {
  return new ApiError(500, 'unexpected_response');
}

function record(value: unknown): Record<string, unknown> | null {
  return typeof value === 'object' && value !== null ? (value as Record<string, unknown>) : null;
}

export function isDeviceInfo(value: unknown): value is DeviceInfo {
  const device = record(value);
  return (
    device !== null &&
    typeof device.id === 'number' &&
    typeof device.label === 'string' &&
    typeof device.created_at === 'string' &&
    (typeof device.last_used_at === 'string' || device.last_used_at === null) &&
    typeof device.current === 'boolean'
  );
}

function isAdminDeviceInfo(value: unknown): value is AdminDeviceInfo {
  const user = record(record(value)?.user);
  return (
    isDeviceInfo(value) &&
    typeof user?.display_name === 'string' &&
    (user.role === 'recorder' || user.role === 'admin')
  );
}

export function parsePairingCode(value: unknown): PairingCode {
  const data = record(value);
  if (
    typeof data?.id !== 'number' ||
    typeof data.code !== 'string' ||
    !/^\d{8}$/.test(data.code) ||
    typeof data.expires_in_seconds !== 'number'
  ) {
    throw unexpected();
  }
  return { id: data.id, code: data.code, expires_in_seconds: data.expires_in_seconds };
}

export function parsePairingStatus(value: unknown): PairingStatus {
  const data = record(value);
  if (
    typeof data?.state !== 'string' ||
    !STATES.includes(data.state) ||
    !(typeof data.id === 'number' || data.id === null) ||
    !(typeof data.device_label === 'string' || data.device_label === null)
  ) {
    throw unexpected();
  }
  return {
    state: data.state as PairingState,
    id: data.id,
    device_label: data.device_label,
  };
}

function deviceList<T>(value: unknown, guard: (item: unknown) => item is T): T[] {
  const devices = record(value)?.devices;
  if (!Array.isArray(devices) || !devices.every(guard)) {
    throw unexpected();
  }
  return devices;
}

export async function fetchDevices(client: ApiClient): Promise<DeviceInfo[]> {
  return deviceList(await client.request('GET', '/devices'), isDeviceInfo);
}

export async function renameDevice(
  client: ApiClient,
  id: number,
  label: string,
): Promise<DeviceInfo> {
  const data = await client.request('PATCH', `/devices/${id}`, { label });
  if (!isDeviceInfo(data)) {
    throw unexpected();
  }
  return data;
}

export async function removeDevice(client: ApiClient, id: number): Promise<void> {
  await client.request('DELETE', `/devices/${id}`);
}

export async function createOwnPairingCode(client: ApiClient): Promise<PairingCode> {
  return parsePairingCode(await client.request('POST', '/pairing/code'));
}

export async function fetchOwnPairingStatus(client: ApiClient): Promise<PairingStatus> {
  return parsePairingStatus(await client.request('GET', '/pairing/code'));
}

export async function cancelOwnPairingCode(client: ApiClient): Promise<void> {
  await client.request('DELETE', '/pairing/code');
}

export async function fetchAllDevices(client: ApiClient): Promise<AdminDeviceInfo[]> {
  return deviceList(await client.request('GET', '/admin/devices'), isAdminDeviceInfo);
}

export async function revokeDevice(client: ApiClient, id: number): Promise<void> {
  await client.request('DELETE', `/admin/devices/${id}`);
}
