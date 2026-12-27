import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { updating } from '../src/updating';
import { ApiError, type ApiClient } from '../src/api/client';
import { fetchSettings, saveTargetTime } from '../src/api/settings';
import { settingsData } from './support/settings-data';
import TargetTimeCard from '../src/components/TargetTimeCard.vue';
import { buttonWithText } from './support/buttons';

vi.mock('../src/api/settings', () => ({ fetchSettings: vi.fn(), saveTargetTime: vi.fn() }));

async function render() {
  const wrapper = mount(TargetTimeCard);
  await flushPromises();
  return wrapper;
}

describe('TargetTimeCard', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.mocked(fetchSettings).mockReset().mockResolvedValue(settingsData());
    vi.mocked(saveTargetTime).mockReset().mockResolvedValue({ target_time: '16:30' });
  });

  it('zeigt die Ablesezeit mit Erklärung', async () => {
    const wrapper = await render();

    expect(wrapper.text()).toContain('Richtzeit für die Ablesung');
    expect(wrapper.text()).toContain('17:00 Uhr');
    expect(wrapper.text()).toContain('Gespeichert wird immer die echte Zeit.');
  });

  it('ändert die Ablesezeit', async () => {
    const wrapper = await render();

    await buttonWithText(wrapper, 'Ändern').trigger('click');
    const input = wrapper.get('input[type="time"]');
    expect((input.element as HTMLInputElement).value).toBe('17:00');
    await input.setValue('16:30');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(saveTargetTime).toHaveBeenCalledWith(expect.anything(), '16:30');
    expect(wrapper.text()).toContain('16:30 Uhr');
    expect(wrapper.get('[role="status"]').text()).toBe('Richtzeit gespeichert.');
    expect(wrapper.find('form').exists()).toBe(false);
  });

  it('bricht das Ändern ab', async () => {
    const wrapper = await render();

    await buttonWithText(wrapper, 'Ändern').trigger('click');
    await buttonWithText(wrapper, 'Abbrechen').trigger('click');

    expect(wrapper.find('form').exists()).toBe(false);
    expect(saveTargetTime).not.toHaveBeenCalled();
  });

  it.each([
    [new ApiError(422, 'target_time_invalid'), 'Bitte eine Uhrzeit wählen.'],
    [new TypeError('offline'), 'Keine Verbindung'],
    [new ApiError(503, 'updating', { code: 'updating' }), 'in einer Minute noch einmal'],
  ])('meldet Fehler beim Speichern', async (error, text) => {
    vi.mocked(saveTargetTime).mockRejectedValue(error);
    const wrapper = await render();

    await buttonWithText(wrapper, 'Ändern').trigger('click');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain(text);
    expect(wrapper.find('form').exists()).toBe(true);
  });

  it('prüft die Eingabe vor dem Senden', async () => {
    const wrapper = await render();

    await buttonWithText(wrapper, 'Ändern').trigger('click');
    await wrapper.get('input[type="time"]').setValue('');
    await wrapper.get('form').trigger('submit');

    expect(saveTargetTime).not.toHaveBeenCalled();
    expect(wrapper.get('[role="alert"]').text()).toBe('Bitte eine Uhrzeit wählen.');
  });

  it('meldet, wenn die Ablesezeit nicht lädt', async () => {
    vi.mocked(fetchSettings).mockRejectedValue(new Error('offline'));

    const wrapper = await render();

    expect(wrapper.get('[role="alert"]').text()).toContain('Keine Verbindung');
    expect(wrapper.text()).not.toContain('Ändern');
  });

  describe('Ablesezeit während einer Aktualisierung', () => {
    afterEach(() => {
      updating.value = false;
    });

    it('meldet einen Ladefehler nicht zusätzlich zum Hinweis der App', async () => {
      vi.mocked(fetchSettings).mockRejectedValue(new Error('offline'));
      updating.value = true;

      const wrapper = await render();

      expect(wrapper.find('[role="alert"]').exists()).toBe(false);
    });
  });
});

describe('Einstellungs-Schnittstelle', () => {
  it('liest und speichert die Ablesezeit', async () => {
    const actual =
      await vi.importActual<typeof import('../src/api/settings')>('../src/api/settings');
    const full = settingsData({ target_time: '16:30' });
    const request = vi.fn().mockResolvedValue(full);
    const client: ApiClient = { request };

    await expect(actual.fetchSettings(client)).resolves.toEqual(full);
    request.mockResolvedValue({ target_time: '16:30' });
    await expect(actual.saveTargetTime(client, '16:30')).resolves.toEqual({ target_time: '16:30' });
    request.mockResolvedValue(full);
    await expect(actual.saveReminderPreferences(client, full.reminders)).resolves.toEqual(full);
    expect(request.mock.calls).toEqual([
      ['GET', '/settings'],
      ['PUT', '/settings/target-time', { target_time: '16:30' }],
      ['PUT', '/settings/reminders', full.reminders],
    ]);

    const broken = [
      null,
      {},
      { ...full, target_time: '16 Uhr' },
      { ...full, target_time: 1630 },
      { ...full, reminders: null },
      { ...full, reminders: { ...full.reminders, lead_minutes: '15' } },
      { ...full, reminders: { ...full.reminders, after_time: '7 Uhr' } },
      { ...full, reminders: { ...full.reminders, before_enabled: 1 } },
      { ...full, push: null },
      { ...full, push: { public_key: 5, subscribed: false } },
      { ...full, push: { public_key: null, subscribed: 'nein' } },
    ];
    for (const body of broken) {
      request.mockResolvedValue(body);
      await expect(actual.fetchSettings(client)).rejects.toMatchObject({
        code: 'unexpected_response',
      });
    }
    for (const body of [null, { target_time: '7' }]) {
      request.mockResolvedValue(body);
      await expect(actual.saveTargetTime(client, '16:30')).rejects.toMatchObject({
        code: 'unexpected_response',
      });
    }
  });
});
