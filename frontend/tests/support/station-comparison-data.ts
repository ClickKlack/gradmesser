import type { ComparisonSlot, StationComparison } from '../../src/api/station-comparison';

/** Erfundener Vergleich mit einer erfundenen Station für Tests. */
export function comparisonSlot(index: number): ComparisonSlot {
  const month = Math.floor(index / 6) + 1;
  const slot = (index % 6) + 1;
  const day = slot === 6 ? 28 : slot * 5;
  return {
    reading_date: `2026-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`,
    year: 2026,
    month,
    slot,
    previous_missing: index === 1,
    current_tenths: index === 0 ? 50 : null,
    station_current_tenths: index === 0 ? 42 : null,
    anomaly_current_tenths: index === 0 ? 8 : null,
    min_tenths: -20,
    station_min_tenths: -15,
    anomaly_min_tenths: -5,
    max_tenths: 100,
    station_max_tenths: index === 2 ? null : 85,
    anomaly_max_tenths: index === 2 ? null : 15,
  };
}

const summary = { mean_tenths: 12.5, median_tenths: -3, n: 4 };
const empty = { mean_tenths: null, median_tenths: null, n: 0 };

export function comparisonData(): StationComparison {
  return {
    station: { station_id: '00042', station_name: 'Musterstadt-Süd' },
    year: 2026,
    slots: Array.from({ length: 72 }, (_, index) => comparisonSlot(index)),
    months: Array.from({ length: 12 }, (_, index) => ({
      month: index + 1,
      current: index === 0 ? summary : empty,
      min: summary,
      max: summary,
    })),
    years: [1979, 2026].map((year) => ({
      year,
      current: year === 2026 ? summary : empty,
      min: summary,
      max: summary,
    })),
    largest: {
      current: [],
      min: [
        { reading_date: '1996-02-10', own_tenths: -100, station_tenths: -40, anomaly_tenths: -60 },
      ],
      max: [
        { reading_date: '2026-01-05', own_tenths: 100, station_tenths: 85, anomaly_tenths: 15 },
      ],
    },
  };
}
