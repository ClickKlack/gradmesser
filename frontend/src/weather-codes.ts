import type { TextKey } from './locales/de';

/** Art des Wettersymbols; Sonne und Mond je nach Tageszeit. */
export type WeatherIconName =
  | 'clear'
  | 'partly'
  | 'cloudy'
  | 'overcast'
  | 'fog'
  | 'rain'
  | 'sleet'
  | 'snow'
  | 'thunder'
  | 'wind';

interface WeatherCode {
  text: TextKey;
  icon: WeatherIconName;
}

/**
 * Codes der DWD-Zuordnung „present_weather“ für weather_reports/poi, geprüft an
 * der Tabelle des DWD (Code 1 bis 31). Der Text kommt aus der Langbezeichnung.
 */
const CODES: Record<number, WeatherCode> = {
  1: { text: 'weatherCode1', icon: 'clear' },
  2: { text: 'weatherCode2', icon: 'partly' },
  3: { text: 'weatherCode3', icon: 'cloudy' },
  4: { text: 'weatherCode4', icon: 'overcast' },
  5: { text: 'weatherCode5', icon: 'fog' },
  6: { text: 'weatherCode6', icon: 'fog' },
  7: { text: 'weatherCode7', icon: 'rain' },
  8: { text: 'weatherCode8', icon: 'rain' },
  9: { text: 'weatherCode9', icon: 'rain' },
  10: { text: 'weatherCode10', icon: 'sleet' },
  11: { text: 'weatherCode11', icon: 'sleet' },
  12: { text: 'weatherCode12', icon: 'sleet' },
  13: { text: 'weatherCode13', icon: 'sleet' },
  14: { text: 'weatherCode14', icon: 'snow' },
  15: { text: 'weatherCode15', icon: 'snow' },
  16: { text: 'weatherCode16', icon: 'snow' },
  17: { text: 'weatherCode17', icon: 'sleet' },
  18: { text: 'weatherCode18', icon: 'rain' },
  19: { text: 'weatherCode19', icon: 'rain' },
  20: { text: 'weatherCode20', icon: 'sleet' },
  21: { text: 'weatherCode21', icon: 'sleet' },
  22: { text: 'weatherCode22', icon: 'snow' },
  23: { text: 'weatherCode23', icon: 'snow' },
  24: { text: 'weatherCode24', icon: 'snow' },
  25: { text: 'weatherCode25', icon: 'snow' },
  26: { text: 'weatherCode26', icon: 'thunder' },
  27: { text: 'weatherCode27', icon: 'thunder' },
  28: { text: 'weatherCode28', icon: 'thunder' },
  29: { text: 'weatherCode29', icon: 'thunder' },
  30: { text: 'weatherCode30', icon: 'thunder' },
  31: { text: 'weatherCode31', icon: 'wind' },
};

/** Unbekannte Codes ergeben NULL; die App zeigt dann nur die Temperaturen. */
export function weatherCode(code: number): WeatherCode | null {
  return CODES[code] ?? null;
}
