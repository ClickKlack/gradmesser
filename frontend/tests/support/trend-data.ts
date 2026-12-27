import type { CompletenessStatistics } from '../../src/api/completeness';
import type { TrendField, TrendStatistics, TrendYear } from '../../src/api/trend';

/** Erfundene Jahresabweichungen 1995 bis 1998; 1998 läuft noch. */
export function trendYears(): TrendYear[] {
  return [
    { year: 1995, anomaly_tenths: -12.4, n: 70, reliable: true, running: false },
    { year: 1996, anomaly_tenths: null, n: 0, reliable: false, running: false },
    { year: 1997, anomaly_tenths: 8.04, n: 40, reliable: false, running: false },
    { year: 1998, anomaly_tenths: 15, n: 12, reliable: false, running: true },
  ];
}

function field(): TrendField {
  return {
    years: trendYears(),
    reliable_years: 1,
    trends: [
      {
        start_year: 1996,
        n_years: 0,
        slope_tenths_per_decade: null,
        line: null,
      },
      {
        start_year: 1979,
        n_years: 2,
        slope_tenths_per_decade: 3.96,
        line: { from_year: 1995, from_tenths: -10, to_year: 1997, to_tenths: 5 },
      },
    ],
  };
}

export function trendData(): TrendStatistics {
  return {
    reference_period: { start_year: 1996, end_year: 2025 },
    year_threshold: 58,
    running_year: 1998,
    current: field(),
    min: { ...field(), reliable_years: 0 },
    max: field(),
  };
}

export function completenessData(): CompletenessStatistics {
  return {
    year_threshold: 58,
    running_year: 2027,
    years: [
      {
        year: 2027,
        running: true,
        expected: 2,
        readings: 2,
        current: { n: 2, reliable: false },
        min: { n: 2, reliable: false },
        max: { n: 1, reliable: false },
        missing: [],
      },
      {
        year: 2026,
        running: false,
        expected: 72,
        readings: 70,
        current: { n: 70, reliable: true },
        min: { n: 69, reliable: true },
        max: { n: 57, reliable: false },
        missing: ['2026-02-28', '2026-12-05'],
      },
    ],
  };
}

/** Ändert einen Eintrag der Testdaten, etwa um eine kaputte Antwort zu bauen. */
export function patch(item: object | undefined, changes: Record<string, unknown>): void {
  if (item === undefined) {
    throw new Error('Eintrag fehlt in den Testdaten.');
  }
  Object.assign(item, changes);
}
