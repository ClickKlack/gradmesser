import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '../src/api/client';
import { updating } from '../src/updating';
import { fetchReportStatus, sendReport, type ReportStatus } from '../src/api/admin';
import { fetchSettings } from '../src/api/settings';
import ReportCard from '../src/components/ReportCard.vue';
import { settingsData } from './support/settings-data';

vi.mock('../src/api/admin', () => ({ fetchReportStatus: vi.fn(), sendReport: vi.fn() }));
vi.mock('../src/api/settings', () => ({ fetchSettings: vi.fn(), saveReportRecipient: vi.fn() }));

const sent = {
  year: 2027,
  month: 2,
  status: 'sent' as const,
  attempts: 1,
  last_error: null,
  sent_at: '2027-03-01T06:00:00Z',
  updated_at: '2027-03-01T06:00:00Z',
};

function status(overrides: Partial<ReportStatus> = {}): ReportStatus {
  return { recipient: 'recorder@example.org', deliveries: [], max_attempts: 5, ...overrides };
}

async function render() {
  const wrapper = mount(ReportCard);
  await flushPromises();
  return wrapper;
}

function options(wrapper: Awaited<ReturnType<typeof render>>, select: string): string[] {
  return wrapper.findAll(`[data-test="${select}"] option`).map((option) => option.text());
}

describe('ReportCard', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date(2027, 2, 15, 9, 0));
    vi.mocked(fetchReportStatus).mockReset().mockResolvedValue(status());
    vi.mocked(sendReport).mockReset();
    vi.mocked(fetchSettings).mockReset().mockResolvedValue(settingsData());
  });

  afterEach(() => vi.useRealTimers());

  it('bietet den Vormonat zur Vorschau und zum Senden an', async () => {
    const wrapper = await render();

    expect(wrapper.get('h2').text()).toBe('Monatsliste');
    expect((wrapper.get('[data-test="report-month"]').element as HTMLSelectElement).value).toBe(
      '2',
    );
    expect((wrapper.get('[data-test="report-year"]').element as HTMLSelectElement).value).toBe(
      '2027',
    );
    expect(options(wrapper, 'report-month')).toEqual(['Januar', 'Februar', 'März']);
    expect(wrapper.get('[data-test="report-preview"]').attributes('href')).toBe(
      '/api/v1/admin/report/preview?month=2027-02',
    );
    expect(wrapper.get('[data-test="report-delivery"]').text()).toBe('Noch nicht verschickt.');
    expect(wrapper.get('[data-test="report-send"]').text()).toBe('Jetzt senden');
    expect(wrapper.find('[data-test="report-recipient"]').exists()).toBe(true);
  });

  it('folgt Monat und Jahr und springt im laufenden Jahr zurück', async () => {
    const wrapper = await render();

    await wrapper.get('[data-test="report-year"]').setValue('2025');
    expect(options(wrapper, 'report-month')).toHaveLength(12);
    await wrapper.get('[data-test="report-month"]').setValue('11');
    expect(wrapper.get('[data-test="report-preview"]').attributes('href')).toContain(
      'month=2025-11',
    );

    await wrapper.get('[data-test="report-month"]').setValue('12');
    await wrapper.get('[data-test="report-year"]').setValue('2027');
    expect(wrapper.get('[data-test="report-preview"]').attributes('href')).toContain(
      'month=2027-03',
    );
  });

  it('zeigt einen verschickten Monat und bietet erneutes Senden', async () => {
    vi.mocked(fetchReportStatus).mockResolvedValue(status({ deliveries: [sent] }));
    vi.mocked(sendReport).mockResolvedValue({
      kind: 'sent',
      status: status({ deliveries: [sent] }),
    });
    const wrapper = await render();

    expect(wrapper.get('[data-test="report-delivery"]').text()).toBe(
      'Verschickt am 01.03.2027, 07:00 Uhr.',
    );
    await wrapper.get('[data-test="report-send"]').trigger('click');
    await flushPromises();

    expect(wrapper.get('[data-test="report-send"]').text()).toBe('Erneut senden');
    expect(sendReport).toHaveBeenCalledWith(expect.anything(), '2027-02');
    expect(wrapper.get('[role="status"]').text()).toBe('Die Monatsliste ist verschickt.');
  });

  it('meldet Fehler beim Senden mit Grund und neuem Stand', async () => {
    const failed = { ...sent, status: 'failed' as const, attempts: 2, last_error: 'Abgelehnt.' };
    vi.mocked(sendReport).mockResolvedValue({
      kind: 'failed',
      detail: 'Abgelehnt.',
      status: status({ deliveries: [failed] }),
    });
    const wrapper = await render();

    await wrapper.get('[data-test="report-send"]').trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain('ließ sich nicht verschicken. Abgelehnt.');
    expect(wrapper.get('[data-test="report-delivery"]').text()).toBe(
      'Zuletzt fehlgeschlagen am 01.03.2027, 07:00 Uhr, Versuch 2 von 5. Abgelehnt.',
    );
  });

  it.each([
    [{ kind: 'not_configured' }, 'Mailversand ist nicht eingerichtet'],
    [{ kind: 'recipient_missing' }, 'Ohne Mailadresse'],
  ] as const)('meldet %j', async (result, text) => {
    vi.mocked(sendReport).mockResolvedValue(result);
    const wrapper = await render();

    await wrapper.get('[data-test="report-send"]').trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain(text);
  });

  it('meldet Verbindungsfehler beim Senden und Laden', async () => {
    vi.mocked(sendReport).mockRejectedValue(new Error('offline'));
    const wrapper = await render();
    await wrapper.get('[data-test="report-send"]').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Keine Verbindung');

    vi.mocked(fetchReportStatus).mockRejectedValue(new Error('offline'));
    const offline = await render();
    expect(offline.text()).toContain('Keine Verbindung');
    expect(offline.find('[data-test="report-delivery"]').exists()).toBe(false);
  });

  it('sperrt das Senden ohne Adresse', async () => {
    vi.mocked(fetchReportStatus).mockResolvedValue(status({ recipient: null }));
    const wrapper = await render();

    expect(wrapper.get('[data-test="report-send"]').attributes('disabled')).toBeDefined();
    expect(wrapper.get('[data-test="report-no-recipient"]').text()).toBe(
      'Ohne Mailadresse wird nichts verschickt.',
    );
  });

  it('warnt deutlich nach fünf Fehlschlägen', async () => {
    const givenUp = {
      ...sent,
      month: 1,
      status: 'failed' as const,
      attempts: 5,
      last_error: 'Server nicht erreichbar.',
    };
    vi.mocked(fetchReportStatus).mockResolvedValue(status({ deliveries: [givenUp] }));

    const wrapper = await render();

    expect(wrapper.get('[data-test="report-given-up"]').text()).toBe(
      'Der Monatsversand für Januar 2027 ist 5-mal fehlgeschlagen und wird nicht mehr automatisch versucht. Server nicht erreichbar.',
    );
  });

  it('lädt den Stand neu, wenn die Adresse gespeichert ist', async () => {
    const wrapper = await render();

    wrapper.findComponent({ name: 'ReportRecipientForm' }).vm.$emit('saved', 'neu@example.org');
    await flushPromises();

    expect(fetchReportStatus).toHaveBeenCalledTimes(2);
  });
  describe('Monatsliste während einer Aktualisierung', () => {
    afterEach(() => {
      updating.value = false;
    });

    it('meldet einen Ladefehler nicht zusätzlich zum Hinweis der App', async () => {
      vi.mocked(fetchReportStatus).mockRejectedValue(new Error('offline'));
      updating.value = true;

      const wrapper = await render();

      expect(wrapper.find('[role="alert"]').exists()).toBe(false);
    });

    it('sagt beim Senden, dass gleich ein neuer Versuch klappt', async () => {
      vi.mocked(sendReport).mockRejectedValue(new ApiError(503, 'updating', { code: 'updating' }));
      const wrapper = await render();
      await wrapper.get('[data-test="report-send"]').trigger('click');
      await flushPromises();

      expect(wrapper.get('[role="alert"]').text()).toBe(
        'Gradmesser wird gerade aktualisiert. Bitte in einer Minute noch einmal versuchen.',
      );
    });
  });
});
