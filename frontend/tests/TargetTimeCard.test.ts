import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError, type ApiClient } from '../src/api/client';
import { fetchSettings, saveTargetTime } from '../src/api/settings';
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
    vi.mocked(fetchSettings).mockReset().mockResolvedValue({ target_time: '17:00' });
    vi.mocked(saveTargetTime).mockReset().mockResolvedValue({ target_time: '16:30' });
  });

  it('zeigt den Richtwert mit Erklärung', async () => {
    const wrapper = await render();

    expect(wrapper.text()).toContain('Richtwert für die Ablesung');
    expect(wrapper.text()).toContain('17:00 Uhr');
    expect(wrapper.text()).toContain('Gespeichert wird immer die echte Zeit.');
  });

  it('ändert den Richtwert', async () => {
    const wrapper = await render();

    await buttonWithText(wrapper, 'Ändern').trigger('click');
    const input = wrapper.get('input[type="time"]');
    expect((input.element as HTMLInputElement).value).toBe('17:00');
    await input.setValue('16:30');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(saveTargetTime).toHaveBeenCalledWith(expect.anything(), '16:30');
    expect(wrapper.text()).toContain('16:30 Uhr');
    expect(wrapper.get('[role="status"]').text()).toBe('Richtwert gespeichert.');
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

  it('meldet, wenn der Richtwert nicht lädt', async () => {
    vi.mocked(fetchSettings).mockRejectedValue(new Error('offline'));

    const wrapper = await render();

    expect(wrapper.get('[role="alert"]').text()).toContain('Keine Verbindung');
    expect(wrapper.text()).not.toContain('Ändern');
  });
});

describe('Einstellungs-Schnittstelle', () => {
  it('liest und speichert den Richtwert', async () => {
    const actual =
      await vi.importActual<typeof import('../src/api/settings')>('../src/api/settings');
    const request = vi.fn().mockResolvedValue({ target_time: '16:30' });
    const client: ApiClient = { request };

    await expect(actual.fetchSettings(client)).resolves.toEqual({ target_time: '16:30' });
    await expect(actual.saveTargetTime(client, '16:30')).resolves.toEqual({ target_time: '16:30' });
    expect(request.mock.calls).toEqual([
      ['GET', '/settings'],
      ['PUT', '/settings/target-time', { target_time: '16:30' }],
    ]);

    for (const body of [null, {}, { target_time: '16 Uhr' }, { target_time: 1630 }]) {
      request.mockResolvedValue(body);
      await expect(actual.fetchSettings(client)).rejects.toMatchObject({
        code: 'unexpected_response',
      });
    }
  });
});
