import { ApiError, type ApiClient } from './client';

export interface ReminderPreferences {
  before_enabled: boolean;
  after_enabled: boolean;
  lead_minutes: number;
  after_time: string;
}

/** Antwort von GET /settings. */
export interface Settings {
  target_time: string;
  reminders: ReminderPreferences;
  /** Mailadresse für die Monatsliste, null ohne Versand. */
  report_recipient: string | null;
  /** Öffentlicher VAPID-Schlüssel, null ohne Push; dazu der Stand dieses Geräts. */
  push: { public_key: string | null; subscribed: boolean };
}

const TIME = /^\d{2}:\d{2}$/;

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null;
}

function isReminderPreferences(value: unknown): value is ReminderPreferences {
  return (
    isRecord(value) &&
    typeof value.before_enabled === 'boolean' &&
    typeof value.after_enabled === 'boolean' &&
    typeof value.lead_minutes === 'number' &&
    typeof value.after_time === 'string' &&
    TIME.test(value.after_time)
  );
}

function isSettings(value: unknown): value is Settings {
  if (!isRecord(value) || typeof value.target_time !== 'string' || !TIME.test(value.target_time)) {
    return false;
  }
  const push = value.push;
  return (
    isReminderPreferences(value.reminders) &&
    (value.report_recipient === null || typeof value.report_recipient === 'string') &&
    isRecord(push) &&
    (push.public_key === null || typeof push.public_key === 'string') &&
    typeof push.subscribed === 'boolean'
  );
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

/** PUT /settings/target-time antwortet nur mit der Ablesezeit. */
export async function saveTargetTime(
  client: ApiClient,
  targetTime: string,
): Promise<{ target_time: string }> {
  const data = await client.request('PUT', '/settings/target-time', { target_time: targetTime });
  if (!isRecord(data) || typeof data.target_time !== 'string' || !TIME.test(data.target_time)) {
    throw new ApiError(200, 'unexpected_response');
  }
  return { target_time: data.target_time };
}

export async function saveReminderPreferences(
  client: ApiClient,
  preferences: ReminderPreferences,
): Promise<Settings> {
  return parse(await client.request('PUT', '/settings/reminders', { ...preferences }));
}

/** Leer heißt: keine Monatsliste per Mail. Eine ungültige Adresse wirft ApiError mit report_recipient_invalid. */
export async function saveReportRecipient(
  client: ApiClient,
  recipient: string | null,
): Promise<Settings> {
  return parse(
    await client.request('PUT', '/settings/report-recipient', { report_recipient: recipient }),
  );
}
