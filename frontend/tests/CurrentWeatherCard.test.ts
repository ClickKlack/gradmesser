import { enableAutoUnmount, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vitest';
import type { CurrentWeather } from '../src/api/current-weather';
import CurrentWeatherCard from '../src/components/CurrentWeatherCard.vue';

const full: CurrentWeather = {
  station_name: 'Musterstadt-Süd',
  temperature: { tenths: -12, measured_at: '2026-12-28T19:50:00Z' },
  period: { from: '2026-12-26', min_tenths: -23, max_tenths: 80 },
  weather: { code: 4, is_day: true, observed_at: '2026-12-28T19:00:00Z' },
};

function render(weather: Partial<CurrentWeather> = {}) {
  return mount(CurrentWeatherCard, { props: { weather: { ...full, ...weather } } });
}

describe('CurrentWeatherCard', () => {
  enableAutoUnmount(afterEach);

  it('zeigt Wetter, Temperatur, Tief und Hoch mit Stand und Quelle', () => {
    const wrapper = render();

    expect(wrapper.get('h2').text()).toBe('Wetterstation Musterstadt-Süd');
    expect(wrapper.get('[data-test="weather-condition"]').text()).toBe('Bedeckt');
    expect(wrapper.get('[data-test="weather-condition"] svg').attributes('data-icon')).toBe(
      'overcast',
    );
    expect(wrapper.get('[data-test="weather-now"]').text()).toBe('Jetzt−1,2 °C');
    expect(wrapper.get('[data-test="weather-min"]').text()).toBe('Tief seit 26.12.−2,3 °C');
    expect(wrapper.get('[data-test="weather-max"]').text()).toBe('Hoch seit 26.12.8,0 °C');
    expect(wrapper.get('[data-test="weather-stamp"]').text()).toBe('Stand 20:50 Uhr');
    expect(wrapper.text()).toContain('Quelle: Deutscher Wetterdienst, eigene Auswertung');
  });

  it('nennt die Station ohne Namen allgemein', () => {
    expect(render({ station_name: null }).get('h2').text()).toBe('Wetterstation');
  });

  it('zeigt nachts bei klarem Himmel den Mond', () => {
    const wrapper = render({
      weather: { code: 1, is_day: false, observed_at: '2026-12-28T19:00:00Z' },
    });

    const icon = wrapper.get('[data-test="weather-condition"] svg');
    expect(icon.attributes('data-icon')).toBe('clear');
    expect(icon.attributes('data-night')).toBe('true');
    expect(wrapper.get('[data-test="weather-condition"]').text()).toBe('Wolkenlos');
  });

  it.each([
    [1, true, 'clear'],
    [2, true, 'partly'],
    [2, false, 'partly'],
    [3, true, 'cloudy'],
    [5, true, 'fog'],
    [8, true, 'rain'],
    [12, true, 'sleet'],
    [15, true, 'snow'],
    [27, true, 'thunder'],
    [31, true, 'wind'],
  ])('zeichnet Code %i (Tag: %s) als %s', (code, isDay, icon) => {
    const wrapper = render({
      weather: { code, is_day: isDay, observed_at: '2026-12-28T19:00:00Z' },
    });

    const svg = wrapper.get('[data-test="weather-condition"] svg');
    expect(svg.attributes('data-icon')).toBe(icon);
    expect(svg.findAll('path, circle').length).toBeGreaterThan(0);
  });

  it('lässt unbekannte Codes und fehlende Meldungen weg', () => {
    expect(
      render({ weather: { code: 99, is_day: true, observed_at: '2026-12-28T19:00:00Z' } })
        .find('[data-test="weather-condition"]')
        .exists(),
    ).toBe(false);
    expect(render({ weather: null }).find('[data-test="weather-condition"]').exists()).toBe(false);
  });

  it('nimmt ohne Temperatur den Stand der Wettermeldung', () => {
    const wrapper = render({ temperature: null });

    expect(wrapper.find('[data-test="weather-now"]').exists()).toBe(false);
    expect(wrapper.get('[data-test="weather-stamp"]').text()).toBe('Stand 20:00 Uhr');
  });

  it('zeigt fehlende Extreme nicht und ohne Zeitstempel keinen Stand', () => {
    const wrapper = render({
      temperature: null,
      weather: null,
      period: { from: '2026-12-26', min_tenths: null, max_tenths: 0 },
    });

    expect(wrapper.find('[data-test="weather-min"]').exists()).toBe(false);
    expect(wrapper.get('[data-test="weather-max"]').text()).toBe('Hoch seit 26.12.0,0 °C');
    expect(wrapper.find('[data-test="weather-stamp"]').exists()).toBe(false);
  });

  it('zeigt ohne Werte gar nichts', () => {
    const wrapper = render({ temperature: null, period: null, weather: null });

    expect(wrapper.find('[data-test="current-weather"]').exists()).toBe(false);
  });
});
