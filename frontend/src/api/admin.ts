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

export interface TaskStatus {
  name: string;
  last_started_at: string | null;
  last_success_at: string | null;
  last_failure_at: string | null;
  last_error: string | null;
}

export interface TasksOverview {
  cron: { last_run_at: string | null; stale: boolean };
  tasks: TaskStatus[];
}

function isNullableString(value: unknown): value is string | null {
  return value === null || typeof value === 'string';
}

function isTaskStatus(value: unknown): value is TaskStatus {
  if (typeof value !== 'object' || value === null) {
    return false;
  }
  const record = value as Record<string, unknown>;
  return (
    typeof record.name === 'string' &&
    isNullableString(record.last_started_at) &&
    isNullableString(record.last_success_at) &&
    isNullableString(record.last_failure_at) &&
    isNullableString(record.last_error)
  );
}

function isTasksOverview(value: unknown): value is TasksOverview {
  if (typeof value !== 'object' || value === null) {
    return false;
  }
  const { cron, tasks } = value as Record<string, unknown>;
  if (typeof cron !== 'object' || cron === null) {
    return false;
  }
  const { last_run_at: lastRun, stale } = cron as Record<string, unknown>;
  return (
    isNullableString(lastRun) &&
    typeof stale === 'boolean' &&
    Array.isArray(tasks) &&
    tasks.every(isTaskStatus)
  );
}

export async function fetchTasks(client: ApiClient): Promise<TasksOverview> {
  const data = await client.request('GET', '/admin/tasks');
  if (!isTasksOverview(data)) {
    throw new ApiError(500, 'unexpected_response');
  }
  return data;
}

export type TestMailResult =
  { kind: 'sent' } | { kind: 'not_configured' } | { kind: 'failed'; detail: string };

/** Testmail an den Admin. Nur Verbindungsfehler werfen; Mailfehler kommen als Ergebnis. */
export async function sendTestMail(client: ApiClient): Promise<TestMailResult> {
  try {
    await client.request('POST', '/admin/mail/test');
    return { kind: 'sent' };
  } catch (error) {
    if (error instanceof ApiError && error.code === 'mail_not_configured') {
      return { kind: 'not_configured' };
    }
    if (error instanceof ApiError && error.code === 'mail_failed') {
      const detail = (error.data as { detail?: unknown } | null)?.detail;
      return { kind: 'failed', detail: typeof detail === 'string' ? detail : '' };
    }
    throw error;
  }
}

/** Ein Monatsversand (SPEC 9.2). */
export interface ReportDelivery {
  year: number;
  month: number;
  status: 'sent' | 'failed';
  attempts: number;
  last_error: string | null;
  sent_at: string | null;
  updated_at: string;
}

export interface ReportStatus {
  recipient: string | null;
  deliveries: ReportDelivery[];
  max_attempts: number;
}

function isReportDelivery(value: unknown): value is ReportDelivery {
  const v = value as Partial<Record<keyof ReportDelivery, unknown>> | null;
  return (
    typeof v === 'object' &&
    v !== null &&
    typeof v.year === 'number' &&
    typeof v.month === 'number' &&
    (v.status === 'sent' || v.status === 'failed') &&
    typeof v.attempts === 'number' &&
    (v.last_error === null || typeof v.last_error === 'string') &&
    (v.sent_at === null || typeof v.sent_at === 'string') &&
    typeof v.updated_at === 'string'
  );
}

function parseReportStatus(data: unknown): ReportStatus {
  const v = data as Partial<Record<keyof ReportStatus, unknown>> | null;
  if (
    typeof v !== 'object' ||
    v === null ||
    (v.recipient !== null && typeof v.recipient !== 'string') ||
    !Array.isArray(v.deliveries) ||
    !v.deliveries.every(isReportDelivery) ||
    typeof v.max_attempts !== 'number'
  ) {
    throw new ApiError(200, 'unexpected_response');
  }
  return { recipient: v.recipient, deliveries: v.deliveries, max_attempts: v.max_attempts };
}

export async function fetchReportStatus(client: ApiClient): Promise<ReportStatus> {
  return parseReportStatus(await client.request('GET', '/admin/report/status'));
}

export type SendReportResult =
  | { kind: 'sent'; status: ReportStatus }
  | { kind: 'not_configured' }
  | { kind: 'recipient_missing' }
  | { kind: 'failed'; detail: string; status: ReportStatus };

/** „Jetzt senden“ oder „Erneut senden“. Nur Verbindungsfehler werfen. */
export async function sendReport(client: ApiClient, month: string): Promise<SendReportResult> {
  try {
    return {
      kind: 'sent',
      status: parseReportStatus(await client.request('POST', '/admin/report/send', { month })),
    };
  } catch (error) {
    if (error instanceof ApiError && error.code === 'mail_not_configured') {
      return { kind: 'not_configured' };
    }
    if (error instanceof ApiError && error.code === 'report_recipient_missing') {
      return { kind: 'recipient_missing' };
    }
    if (error instanceof ApiError && error.code === 'mail_failed') {
      const detail = (error.data as { detail?: unknown } | null)?.detail;
      return {
        kind: 'failed',
        detail: typeof detail === 'string' ? detail : '',
        status: parseReportStatus(error.data),
      };
    }
    throw error;
  }
}
