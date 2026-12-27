import { ApiError, type ApiClient } from './client';

export interface ReminderPreferences {
  before_enabled: boolean;
  after_enabled: boolean;
  lead_minutes: number;
  after_time: string;
}

/** Referenzzeitraum und Schwellwert, gelten für alle Auswertungen (SPEC 7.1). */
export interface AnalysisPreferences {
  reference_period: { start_year: number; end_year: number };
  year_threshold: number;
}

/** Wie gespeichert, dazu das letzte Jahr, das als Ende erlaubt ist. */
export interface AnalysisSettings extends AnalysisPreferences {
  last_year: number;
}

/** Antwort von GET /settings. */
export interface Settings {
  target_time: string;
  reminders: ReminderPreferences;
  /** Mailadresse für die Monatsliste, null ohne Versand. */
  report_recipient: string | null;
  analysis: AnalysisSettings;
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

function isAnalysisSettings(value: unknown): value is AnalysisSettings {
  if (!isRecord(value) || !isRecord(value.reference_period)) {
    return false;
  }
  const period = value.reference_period;
  return (
    Number.isInteger(period.start_year) &&
    Number.isInteger(period.end_year) &&
    Number.isInteger(value.year_threshold) &&
    Number.isInteger(value.last_year)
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
    isAnalysisSettings(value.analysis) &&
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

/** Ungültige Werte werfen ApiError mit reference_period_invalid oder year_threshold_invalid. */
export async function saveAnalysis(
  client: ApiClient,
  preferences: AnalysisPreferences,
): Promise<Settings> {
  return parse(
    await client.request('PUT', '/settings/analysis', {
      reference_period: { ...preferences.reference_period },
      year_threshold: preferences.year_threshold,
    }),
  );
}
