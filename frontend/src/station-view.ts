import { ref } from 'vue';
import type { StationHeader } from './api/history';
import { formatTenths } from './format';
import { t } from './i18n';

/**
 * Schalter „Wetterstation einblenden“ für A2, A3 und A6 (SPEC 7.5). Standard aus;
 * eingeschaltet bleibt er beim Wechsel zwischen den Ansichten, bis die App neu lädt.
 */
export const showStation = ref(false);

/** Name der Station für Legende und Überschrift, auch solange der Name noch fehlt. */
export function stationLabel(station: StationHeader): string {
  return station.station_name === null
    ? t('stationSeriesNameless')
    : t('stationSeriesName', { name: station.station_name });
}

/** Unterschied in neutralen Worten: „höher“, „niedriger“, nie „Fehler“ (SPEC 7.5). */
export function describeDifference(difference: number): string {
  if (difference === 0) {
    return t('stationOwnEqual');
  }
  const amount = formatTenths(Math.abs(difference));
  return difference > 0
    ? t('stationOwnHigher', { difference: amount })
    : t('stationOwnLower', { difference: amount });
}
