import { enableAutoUnmount, flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { updating } from '../src/updating';
import { ApiError } from '../src/api/client';
import { fetchDevices, removeDevice, renameDevice, type DeviceInfo } from '../src/api/devices';
import DevicesView from '../src/views/DevicesView.vue';
import { buttonWithText } from './support/buttons';
import { mountWithRouter } from './support/mountWithRouter';

vi.mock('../src/api/devices', () => ({
  fetchDevices: vi.fn(),
  renameDevice: vi.fn(),
  removeDevice: vi.fn(),
}));

const phone: DeviceInfo = {
  id: 2,
  label: 'Handy',
  created_at: '2027-03-14T15:00:00Z',
  last_used_at: '2027-03-15T23:30:00Z',
  current: true,
};
const computer: DeviceInfo = {
  id: 3,
  label: 'Computer',
  created_at: '2027-03-10T08:00:00Z',
  last_used_at: null,
  current: false,
};

async function render() {
  const result = await mountWithRouter(DevicesView, '/devices');
  await flushPromises();
  return result.wrapper;
}

describe('DevicesView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.mocked(fetchDevices).mockReset().mockResolvedValue([phone, computer]);
    vi.mocked(renameDevice).mockReset();
    vi.mocked(removeDevice).mockReset().mockResolvedValue();
  });

  it('zeigt Geräte mit Tagen in Ortszeit und markiert das aktuelle', async () => {
    const wrapper = await render();
    const cards = wrapper.findAll('[data-test="device"]');

    expect(cards[0]?.text()).toContain('Handy');
    expect(cards[0]?.text()).toContain('Dieses Gerät');
    expect(cards[0]?.text()).toContain('Angemeldet am 14.03.2027');
    expect(cards[0]?.text()).toContain('Zuletzt genutzt am 16.03.2027');
    expect(cards[1]?.text()).toContain('Noch nicht genutzt');
    expect(wrapper.text()).toContain('Höchstens fünf Geräte');
  });

  it('bietet Entfernen nur für andere Geräte an', async () => {
    const cards = (await render()).findAll('[data-test="device"]');

    expect(cards[0]?.text()).not.toContain('Entfernen');
    expect(cards[1]?.text()).toContain('Entfernen');
  });

  it('benennt ein Gerät um', async () => {
    vi.mocked(renameDevice).mockResolvedValue({ ...computer, label: 'Laptop' });
    const wrapper = await render();

    const computerCard = wrapper.findAll('[data-test="device"]')[1];
    await computerCard?.get('button').trigger('click');
    await wrapper.get('input').setValue('Laptop');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(renameDevice).toHaveBeenCalledWith(expect.anything(), 3, 'Laptop');
    expect(wrapper.findAll('[data-test="device"]')[1]?.text()).toContain('Laptop');
    expect(wrapper.find('form').exists()).toBe(false);
  });

  it.each([
    [new ApiError(422, 'label_invalid'), 'Bitte einen Namen mit 1 bis 40 Zeichen eingeben.'],
    [new TypeError('offline'), 'Keine Verbindung'],
    [new ApiError(503, 'updating', { code: 'updating' }), 'in einer Minute noch einmal'],
  ])('meldet Fehler beim Umbenennen', async (error, text) => {
    vi.mocked(renameDevice).mockRejectedValue(error);
    const wrapper = await render();

    await buttonWithText(wrapper, 'Umbenennen').trigger('click');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain(text);
    expect(wrapper.find('form').exists()).toBe(true);
  });

  it('bricht das Umbenennen ab', async () => {
    const wrapper = await render();

    await buttonWithText(wrapper, 'Umbenennen').trigger('click');
    await buttonWithText(wrapper, 'Abbrechen').trigger('click');

    expect(wrapper.find('form').exists()).toBe(false);
  });

  it('entfernt ein Gerät erst nach Rückfrage', async () => {
    const wrapper = await render();

    await buttonWithText(wrapper, 'Entfernen').trigger('click');
    expect(wrapper.text()).toContain('„Computer“ wirklich entfernen?');
    await buttonWithText(wrapper, 'Abbrechen').trigger('click');
    expect(removeDevice).not.toHaveBeenCalled();

    await buttonWithText(wrapper, 'Entfernen').trigger('click');
    await buttonWithText(wrapper, 'Ja, entfernen').trigger('click');
    await flushPromises();

    expect(removeDevice).toHaveBeenCalledWith(expect.anything(), 3);
    expect(wrapper.findAll('[data-test="device"]')).toHaveLength(1);
  });

  it('meldet Fehler beim Entfernen und Laden', async () => {
    vi.mocked(removeDevice).mockRejectedValue(new Error('offline'));
    const wrapper = await render();
    await buttonWithText(wrapper, 'Entfernen').trigger('click');
    await buttonWithText(wrapper, 'Ja, entfernen').trigger('click');
    await flushPromises();
    const alerts = wrapper.findAll('[role="alert"]').map((alert) => alert.text());
    expect(alerts.some((text) => text.includes('Keine Verbindung'))).toBe(true);

    vi.mocked(fetchDevices).mockRejectedValue(new Error('offline'));
    const failed = await render();
    expect(failed.get('[role="alert"]').text()).toContain('Keine Verbindung');
  });
  describe('Geräte während einer Aktualisierung', () => {
    afterEach(() => {
      updating.value = false;
    });

    it('meldet einen Ladefehler nicht zusätzlich zum Hinweis der App', async () => {
      vi.mocked(fetchDevices).mockRejectedValue(new Error('offline'));
      updating.value = true;

      const wrapper = await render();

      expect(wrapper.find('[role="alert"]').exists()).toBe(false);
    });

    it('sagt beim Entfernen, dass gleich ein neuer Versuch klappt', async () => {
      vi.mocked(removeDevice).mockRejectedValue(
        new ApiError(503, 'updating', { code: 'updating' }),
      );
      const wrapper = await render();
      await buttonWithText(wrapper, 'Entfernen').trigger('click');
      await buttonWithText(wrapper, 'Ja, entfernen').trigger('click');
      await flushPromises();

      const alerts = wrapper.findAll('[role="alert"]').map((alert) => alert.text());
      expect(alerts).toContain(
        'Gradmesser wird gerade aktualisiert. Bitte in einer Minute noch einmal versuchen.',
      );
    });
  });
});
