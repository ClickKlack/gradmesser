import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '../src/api/client';
import { fetchStation, saveStation, type StationStatus } from '../src/api/station';
import StationCard from '../src/components/StationCard.vue';
import { buttonWithText } from './support/buttons';

vi.mock('../src/api/station', () => ({ fetchStation: vi.fn(), saveStation: vi.fn() }));

const loaded: StationStatus = {
  station_id: '00042',
  station_name: 'Musterstadt-Süd',
  weather_report_id: null,
  pending: false,
  historical_loaded_on: '2027-03-14',
  daily: 17167,
  first_daily: '1979-01-01',
  last_daily: '2027-03-13',
  hourly: 67506,
};
const pending = {
  ...loaded,
  station_name: null,
  pending: true,
  historical_loaded_on: null,
  daily: 0,
  first_daily: null,
  last_daily: null,
  hourly: 0,
} satisfies StationStatus;

async function render() {
  const wrapper = mount(StationCard);
  await flushPromises();
  return wrapper;
}

describe('StationCard', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.mocked(fetchStation)
      .mockReset()
      .mockResolvedValue({ station_id: null, weather_report_id: null });
    vi.mocked(saveStation).mockReset().mockResolvedValue(pending);
  });

  it('bietet das Eintragen an, solange keine Station da ist', async () => {
    const wrapper = await render();

    expect(wrapper.text()).toContain('Noch keine Station eingetragen.');
    expect(wrapper.text()).toContain('Quelle: Deutscher Wetterdienst, Lizenz CC BY 4.0');
    expect(buttonWithText(wrapper, 'Station eintragen').exists()).toBe(true);
  });

  it('trägt eine Station ein und kündigt den Abruf an', async () => {
    const wrapper = await render();

    await buttonWithText(wrapper, 'Station eintragen').trigger('click');
    await wrapper.get('input').setValue(' 42 ');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(saveStation).toHaveBeenCalledWith(expect.anything(), '42', '');
    expect(wrapper.text()).toContain('Station 00042: Name folgt mit dem ersten Abruf');
    expect(wrapper.get('[data-test="station-pending"]').text()).toContain('beim nächsten Cronlauf');
    expect(wrapper.find('form').exists()).toBe(false);
  });

  it('zeigt Name und Umfang der geladenen Daten', async () => {
    vi.mocked(fetchStation).mockResolvedValue(loaded);
    const wrapper = await render();

    expect(wrapper.text()).toContain('Station 00042: Musterstadt-Süd');
    expect(wrapper.text()).toContain('17.167 Tageswerte vom 1. Januar 1979 bis 13. März 2027');
    expect(wrapper.text()).toContain('67.506 Stundenwerte');
    expect(wrapper.find('[data-test="station-pending"]').exists()).toBe(false);
  });

  it('lässt die ID ändern und mit leerem Feld entfernen', async () => {
    vi.mocked(fetchStation).mockResolvedValue(loaded);
    vi.mocked(saveStation).mockResolvedValue({ station_id: null, weather_report_id: null });
    const wrapper = await render();

    await buttonWithText(wrapper, 'Ändern').trigger('click');
    expect((wrapper.get('input').element as HTMLInputElement).value).toBe('00042');
    await wrapper.get('input').setValue('');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(saveStation).toHaveBeenCalledWith(expect.anything(), '', '');
    expect(wrapper.text()).toContain('Noch keine Station eingetragen.');
  });

  it('bricht das Ändern ab', async () => {
    const wrapper = await render();

    await buttonWithText(wrapper, 'Station eintragen').trigger('click');
    await buttonWithText(wrapper, 'Abbrechen').trigger('click');

    expect(wrapper.find('form').exists()).toBe(false);
    expect(saveStation).not.toHaveBeenCalled();
  });

  it('prüft die Eingabe vor dem Senden', async () => {
    const wrapper = await render();

    await buttonWithText(wrapper, 'Station eintragen').trigger('click');
    await wrapper.get('input').setValue('12a');
    await wrapper.get('form').trigger('submit');

    expect(saveStation).not.toHaveBeenCalled();
    expect(wrapper.get('[role="alert"]').text()).toBe(
      'Die Stations-ID besteht aus bis zu fünf Ziffern.',
    );
  });

  it.each([
    [new ApiError(422, 'station_id_invalid'), 'bis zu fünf Ziffern'],
    [new TypeError('offline'), 'Keine Verbindung'],
  ])('meldet Fehler beim Speichern', async (error, text) => {
    vi.mocked(saveStation).mockRejectedValue(error);
    const wrapper = await render();

    await buttonWithText(wrapper, 'Station eintragen').trigger('click');
    await wrapper.get('input').setValue('42');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain(text);
    expect(wrapper.find('form').exists()).toBe(true);
  });

  it('meldet, wenn der Stand nicht lädt', async () => {
    vi.mocked(fetchStation).mockRejectedValue(new TypeError('offline'));
    const wrapper = await render();

    expect(wrapper.get('[role="alert"]').text()).toContain('Keine Verbindung');
  });

  it('zeigt die Kennung der Wettermeldung oder ihr Fehlen', async () => {
    vi.mocked(fetchStation).mockResolvedValue(loaded);
    const without = await render();
    expect(without.get('[data-test="station-report"]').text()).toBe(
      'Ohne Wettermeldung: kein Wettersymbol auf der Startseite.',
    );

    vi.mocked(fetchStation).mockResolvedValue({ ...loaded, weather_report_id: 'P0042' });
    const withReport = await render();
    expect(withReport.get('[data-test="station-report"]').text()).toBe('Wettermeldung: P0042');
  });

  it('speichert die Kennung in Großbuchstaben', async () => {
    vi.mocked(fetchStation).mockResolvedValue({ ...loaded, weather_report_id: 'P0042' });
    const wrapper = await render();

    await buttonWithText(wrapper, 'Ändern').trigger('click');
    const report = wrapper.get('[data-test="station-report-input"]');
    expect((report.element as HTMLInputElement).value).toBe('P0042');
    await report.setValue(' a191_ ');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(saveStation).toHaveBeenCalledWith(expect.anything(), '00042', 'A191_');
  });

  it('prüft die Kennung vor dem Senden', async () => {
    const wrapper = await render();

    await buttonWithText(wrapper, 'Station eintragen').trigger('click');
    await wrapper.get('input').setValue('42');
    await wrapper.get('[data-test="station-report-input"]').setValue('10-88');
    await wrapper.get('form').trigger('submit');

    expect(saveStation).not.toHaveBeenCalled();
    expect(wrapper.get('[role="alert"]').text()).toBe(
      'Die Kennung besteht aus fünf Zeichen: Ziffern, Buchstaben oder _.',
    );
  });

  it('meldet eine abgelehnte Kennung', async () => {
    vi.mocked(saveStation).mockRejectedValue(new ApiError(422, 'weather_report_id_invalid'));
    const wrapper = await render();

    await buttonWithText(wrapper, 'Station eintragen').trigger('click');
    await wrapper.get('input').setValue('42');
    await wrapper.get('[data-test="station-report-input"]').setValue('P0042');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain('fünf Zeichen');
  });
});
