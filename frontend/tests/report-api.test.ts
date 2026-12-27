import { describe, expect, it, vi } from 'vitest';
import { fetchReportStatus, sendReport } from '../src/api/admin';
import { ApiError, type ApiClient } from '../src/api/client';
import { saveReportRecipient } from '../src/api/settings';
import { settingsData } from './support/settings-data';

const delivery = {
  year: 2026,
  month: 12,
  status: 'sent',
  attempts: 1,
  last_error: null,
  sent_at: '2027-01-01T06:00:00Z',
  updated_at: '2027-01-01T06:00:00Z',
};
const status = { recipient: 'recorder@example.org', deliveries: [delivery], max_attempts: 5 };

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return { request: vi.fn().mockResolvedValue(result) };
}

function failing(error: unknown): ApiClient {
  return { request: vi.fn().mockRejectedValue(error) };
}

describe('Monatsversand-Schnittstelle', () => {
  it('liest den Stand', async () => {
    const api = client(status);

    await expect(fetchReportStatus(api)).resolves.toEqual(status);
    expect(api.request).toHaveBeenCalledWith('GET', '/admin/report/status');
  });

  it.each([
    null,
    { ...status, recipient: 3 },
    { ...status, deliveries: {} },
    { ...status, deliveries: [{ ...delivery, status: 'pending' }] },
    { ...status, deliveries: [{ ...delivery, sent_at: 1 }] },
    { ...status, deliveries: [{ ...delivery, last_error: false }] },
    { ...status, deliveries: [null] },
    { ...status, max_attempts: '5' },
  ])('lehnt unerwartete Antwort ab: %j', async (body) => {
    await expect(fetchReportStatus(client(body))).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });

  it('sendet einen Monat', async () => {
    const api = client(status);

    await expect(sendReport(api, '2026-12')).resolves.toEqual({ kind: 'sent', status });
    expect(api.request).toHaveBeenCalledWith('POST', '/admin/report/send', { month: '2026-12' });
  });

  it.each([
    [new ApiError(409, 'mail_not_configured'), { kind: 'not_configured' }],
    [new ApiError(409, 'report_recipient_missing'), { kind: 'recipient_missing' }],
    [
      new ApiError(502, 'mail_failed', { code: 'mail_failed', detail: 'Abgelehnt.', ...status }),
      { kind: 'failed', detail: 'Abgelehnt.', status },
    ],
    [
      new ApiError(502, 'mail_failed', { code: 'mail_failed', ...status }),
      { kind: 'failed', detail: '', status },
    ],
  ])('meldet %s als Ergebnis', async (error, expected) => {
    await expect(sendReport(failing(error), '2026-12')).resolves.toEqual(expected);
  });

  it('wirft Verbindungsfehler weiter', async () => {
    await expect(sendReport(failing(new Error('offline')), '2026-12')).rejects.toThrow('offline');
  });

  it('speichert die Adresse in den Einstellungen', async () => {
    const saved = settingsData({ report_recipient: 'recorder@example.org' });
    const api = client(saved);

    await expect(saveReportRecipient(api, 'recorder@example.org')).resolves.toEqual(saved);
    expect(api.request).toHaveBeenCalledWith('PUT', '/settings/report-recipient', {
      report_recipient: 'recorder@example.org',
    });
    await expect(
      saveReportRecipient(client({ ...saved, report_recipient: 5 }), null),
    ).rejects.toMatchObject({ code: 'unexpected_response' });
  });
});
