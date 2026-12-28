import { describe, expect, it } from 'vitest';
import { t } from '../src/i18n';
import { weatherCode } from '../src/weather-codes';

describe('Wettercodes des DWD', () => {
  it('kennt alle 31 Codes der Zuordnung „present_weather“', () => {
    for (let code = 1; code <= 31; code++) {
      expect(weatherCode(code)).not.toBeNull();
    }
  });

  it.each([
    [1, 'Wolkenlos', 'clear'],
    [2, 'Heiter', 'partly'],
    [3, 'Bewölkt', 'cloudy'],
    [4, 'Bedeckt', 'overcast'],
    [6, 'Gefrierender Nebel', 'fog'],
    [9, 'Kräftiger Regen', 'rain'],
    [10, 'Gefrierender Regen', 'sleet'],
    [17, 'Eiskörner', 'sleet'],
    [19, 'Kräftiger Regenschauer', 'rain'],
    [21, 'Kräftiger Schneeregenschauer', 'sleet'],
    [24, 'Graupelschauer', 'snow'],
    [26, 'Gewitter ohne Niederschlag', 'thunder'],
    [30, 'Kräftiges Gewitter mit Hagel', 'thunder'],
    [31, 'Böen', 'wind'],
  ])('Code %i heißt „%s“ mit Symbol %s', (code, text, icon) => {
    const entry = weatherCode(code);

    expect(entry === null ? null : t(entry.text)).toBe(text);
    expect(entry?.icon).toBe(icon);
  });

  it.each([0, 32, -1, 4.5])('kennt Code %d nicht', (code) => {
    expect(weatherCode(code)).toBeNull();
  });
});
