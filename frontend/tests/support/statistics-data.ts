import type {
  FieldSummary,
  MonthField,
  MonthSlot,
  MonthStatistics,
  YearField,
  YearMonth,
  YearSlot,
  YearStatistics,
} from '../../src/api/statistics';

/** Erfundene Auswertungen für Tests. */
export const summary: FieldSummary = {
  n: 5,
  mean_tenths: 11.6667,
  median_tenths: 10,
  min_tenths: -37,
  max_tenths: 98,
};

export const monthField: MonthField = {
  ...summary,
  reliable: true,
  anomaly_tenths: 12.4,
  previous_year: { ...summary, mean_tenths: 20 },
  reference: { ...summary, mean_tenths: -5.5, n: 180 },
};

export function monthSlot(slot: number, current: number | null): MonthSlot {
  return {
    slot,
    reading_date: [
      '2026-12-05',
      '2026-12-10',
      '2026-12-15',
      '2026-12-20',
      '2026-12-25',
      '2026-12-31',
    ][slot - 1] as string,
    current_tenths: current,
    min_tenths: -20,
    max_tenths: 40,
    previous_current_tenths: 15,
    previous_min_tenths: null,
    previous_max_tenths: 30,
    reference_current_tenths: slot === 3 ? null : 12.5,
    reference_min_tenths: -15,
    reference_max_tenths: 35,
  };
}

export const month: MonthStatistics = {
  year: 2026,
  month: 12,
  running: false,
  reference_period: { start_year: 1996, end_year: 2025 },
  slots: [1, 2, 3, 4, 5, 6].map((slot) => monthSlot(slot, slot === 2 ? null : slot * 10)),
  station: null,
  summary: {
    current: monthField,
    min: { ...monthField, n: 2, reliable: false, anomaly_tenths: 0 },
    max: { ...monthField, anomaly_tenths: null },
  },
};

const yearField: YearField = {
  ...summary,
  n: 64,
  reliable: true,
  anomaly_tenths: -3,
  previous_year_mean_tenths: 90.5,
  warmest_dates: ['2026-07-20', '2026-08-05'],
  coldest_dates: ['2026-01-10'],
};

function yearSlot(index: number): YearSlot {
  const month = Math.floor(index / 6) + 1;
  const band = index === 1 ? null : { p10: -30, median: 10, p90: 52 };
  return {
    reading_date: `2026-${String(month).padStart(2, '0')}-${String(((index % 6) + 1) * 5).padStart(2, '0')}`,
    month,
    slot: (index % 6) + 1,
    current_tenths: index === 0 ? -12 : 20,
    min_tenths: null,
    max_tenths: 80,
    band_current: band,
    band_min: band,
    band_max: band,
  };
}

function yearMonth(month: number): YearMonth {
  const field = {
    ...summary,
    reliable: month !== 3,
    reference_mean_tenths: month === 4 ? null : 30.25,
  };
  return { month, current: field, min: field, max: field };
}

export const year: YearStatistics = {
  year: 2026,
  running: true,
  reference_period: { start_year: 1996, end_year: 2025 },
  slots: Array.from({ length: 72 }, (_, index) => yearSlot(index)),
  station: null,
  months: Array.from({ length: 12 }, (_, index) => yearMonth(index + 1)),
  summary: {
    current: yearField,
    min: { ...yearField, n: 40, reliable: false },
    max: { ...yearField, warmest_dates: [] },
  },
};
