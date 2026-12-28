import { enableAutoUnmount, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import StationToggle from '../src/components/StationToggle.vue';
import { describeDifference, showStation, stationLabel } from '../src/station-view';

describe('Anzeige der Wetterstation', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    showStation.value = false;
  });

  it('nennt die Station, auch solange der Name fehlt', () => {
    expect(stationLabel({ station_id: '00042', station_name: 'Musterstadt-Süd' })).toBe(
      'Wetterstation Musterstadt-Süd',
    );
    expect(stationLabel({ station_id: '00042', station_name: null })).toBe('Wetterstation');
  });

  it.each([
    [22, 'eigener Wert 2,2 °C höher'],
    [-5, 'eigener Wert 0,5 °C niedriger'],
    [0, 'eigener Wert gleich'],
  ])('beschreibt den Unterschied %i neutral', (difference, text) => {
    expect(describeDifference(difference)).toBe(text);
  });

  it('ist zunächst aus und zeigt eingeschaltet Hilfetext und Quelle', async () => {
    const wrapper = mount(StationToggle, { props: { field: 'current' } });

    expect(wrapper.get<HTMLInputElement>('[data-test="show-station"]').element.checked).toBe(false);
    expect(wrapper.text()).toBe('Wetterstation einblenden');

    await wrapper.get('[data-test="show-station"]').setValue(true);

    expect(showStation.value).toBe(true);
    expect(wrapper.get('[data-test="station-help"]').text()).toContain('Unterschiede sind normal.');
    expect(wrapper.get('[data-test="station-source"]').text()).toBe(
      'Quelle: Deutscher Wetterdienst, eigene Auswertung',
    );
    expect(wrapper.get('[data-test="station-time-hint"]').text()).toBe(
      'Für den Stichtagswert gibt es den Vergleich nur, wenn die Ablesezeit bekannt ist.',
    );
  });

  it.each(['min', 'max'] as const)('braucht bei %s keinen Hinweis auf die Ablesezeit', (field) => {
    showStation.value = true;
    const wrapper = mount(StationToggle, { props: { field } });

    expect(wrapper.find('[data-test="station-help"]').exists()).toBe(true);
    expect(wrapper.find('[data-test="station-time-hint"]').exists()).toBe(false);
  });

  it('zeigt den Hinweis erst, wenn die Station eingeblendet ist', () => {
    const wrapper = mount(StationToggle, { props: { field: 'current' } });

    expect(wrapper.find('[data-test="station-time-hint"]').exists()).toBe(false);
  });
});
