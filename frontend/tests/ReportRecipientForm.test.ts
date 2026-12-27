import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { updating } from '../src/updating';
import { ApiError } from '../src/api/client';
import { fetchSettings, saveReportRecipient } from '../src/api/settings';
import ReportRecipientCard from '../src/components/ReportRecipientCard.vue';
import ReportRecipientForm from '../src/components/ReportRecipientForm.vue';
import { settingsData } from './support/settings-data';

vi.mock('../src/api/settings', () => ({ fetchSettings: vi.fn(), saveReportRecipient: vi.fn() }));

async function render() {
  const wrapper = mount(ReportRecipientForm);
  await flushPromises();
  return wrapper;
}

function input(wrapper: Awaited<ReturnType<typeof render>>): HTMLInputElement {
  return wrapper.get('[data-test="report-recipient-input"]').element as HTMLInputElement;
}

describe('ReportRecipientForm', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.mocked(fetchSettings)
      .mockReset()
      .mockResolvedValue(settingsData({ report_recipient: 'recorder@example.org' }));
    vi.mocked(saveReportRecipient).mockReset();
  });

  it('zeigt die gespeicherte Adresse', async () => {
    expect(input(await render()).value).toBe('recorder@example.org');
  });

  it('speichert eine neue Adresse und meldet sie', async () => {
    vi.mocked(saveReportRecipient).mockResolvedValue(
      settingsData({ report_recipient: 'neu@example.org' }),
    );
    const wrapper = await render();

    await wrapper.get('[data-test="report-recipient-input"]').setValue(' neu@example.org ');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(saveReportRecipient).toHaveBeenCalledWith(expect.anything(), 'neu@example.org');
    expect(wrapper.get('[role="status"]').text()).toBe('Adresse gespeichert.');
    expect(wrapper.emitted('saved')).toEqual([['neu@example.org']]);
  });

  it('entfernt die Adresse, wenn das Feld leer ist', async () => {
    vi.mocked(saveReportRecipient).mockResolvedValue(settingsData({ report_recipient: null }));
    const wrapper = await render();

    await wrapper.get('[data-test="report-recipient-input"]').setValue('');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(saveReportRecipient).toHaveBeenCalledWith(expect.anything(), null);
    expect(wrapper.get('[role="status"]').text()).toContain('keine Mail mehr');
  });

  it('meldet eine ungültige Adresse und Verbindungsfehler', async () => {
    vi.mocked(saveReportRecipient).mockRejectedValueOnce(
      new ApiError(422, 'report_recipient_invalid'),
    );
    const wrapper = await render();

    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.get('[role="alert"]').text()).toBe('Das ist keine gültige Mailadresse.');

    vi.mocked(saveReportRecipient).mockRejectedValueOnce(new Error('offline'));
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.get('[role="alert"]').text()).toContain('Keine Verbindung');
  });

  it('sperrt das Feld, wenn die Einstellungen nicht laden', async () => {
    vi.mocked(fetchSettings).mockRejectedValue(new Error('offline'));
    const wrapper = await render();

    expect(input(wrapper).disabled).toBe(true);
    expect(wrapper.get('[role="alert"]').text()).toContain('Keine Verbindung');
  });

  it('steht in den Einstellungen mit Erklärung', async () => {
    const card = mount(ReportRecipientCard);
    await flushPromises();

    expect(card.get('h2').text()).toBe('Monatsliste per Mail');
    expect(card.text()).toContain('Am Anfang jedes Monats');
    expect(card.find('[data-test="report-recipient"]').exists()).toBe(true);
  });
  describe('Während einer Aktualisierung', () => {
    afterEach(() => {
      updating.value = false;
    });

    it('meldet einen Ladefehler nicht zusätzlich zum Hinweis der App', async () => {
      vi.mocked(fetchSettings).mockRejectedValue(new Error('offline'));
      updating.value = true;

      const wrapper = await render();

      expect(wrapper.find('[role="alert"]').exists()).toBe(false);
    });

    it('sagt beim Speichern, dass gleich ein neuer Versuch klappt', async () => {
      vi.mocked(saveReportRecipient).mockRejectedValue(
        new ApiError(503, 'updating', { code: 'updating' }),
      );
      const wrapper = await render();
      await wrapper.get('form').trigger('submit');
      await flushPromises();

      expect(wrapper.get('[role="alert"]').text()).toBe(
        'Gradmesser wird gerade aktualisiert. Bitte in einer Minute noch einmal versuchen.',
      );
    });
  });
});
