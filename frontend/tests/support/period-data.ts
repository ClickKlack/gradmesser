import type {
  DecadeField,
  DecadeStatistics,
  MonthOverYears,
  MonthOverYearsField,
  PeriodYear,
  SeasonField,
  SeasonStatistics,
} from '../../src/api/periods';
import type { FieldSummary } from '../../src/api/statistics';

/** Jede Abfrage liefert eine eigene Kopie, damit ein Test, der Daten verändert, keinen anderen stört. */
const SUMMARY: FieldSummary = {
  n: 14,
  mean_tenths: 208.571,
  median_tenths: 220,
  min_tenths: 180,
  max_tenths: 300,
};

function freshSummary(): FieldSummary {
  return { ...SUMMARY };
}

/** Erfundene Julis 2024 bis 2027; 2025 hat zu wenige Werte, 2027 läuft noch. */
export function periodYears(): PeriodYear[] {
  return [
    { ...freshSummary(), year: 2024, n: 6, mean_tenths: 220, reliable: true, running: false },
    { ...freshSummary(), year: 2025, n: 2, mean_tenths: 280, reliable: false, running: false },
    { ...freshSummary(), year: 2026, n: 6, mean_tenths: 181.25, reliable: true, running: false },
    { ...freshSummary(), year: 2027, n: 2, mean_tenths: 250, reliable: false, running: true },
  ];
}

function monthField(): MonthOverYearsField {
  return {
    summary: freshSummary(),
    reference: { ...freshSummary(), n: 180, mean_tenths: 200.4 },
    years: periodYears(),
    ranking: [
      { rank: 1, year: 2024, mean_tenths: 220 },
      { rank: 2, year: 2026, mean_tenths: 181.25 },
    ],
  };
}

export function monthOverYearsData(): MonthOverYears {
  return {
    month: 7,
    reference_period: { start_year: 1996, end_year: 2025 },
    station: null,
    current: monthField(),
    min: { ...monthField(), ranking: [] },
    max: monthField(),
  };
}

function seasonField(anomaly: number): SeasonField {
  return {
    reference: { ...freshSummary(), mean_tenths: -10.5 },
    years: periodYears().map((entry) => ({ ...entry, anomaly_tenths: anomaly })),
    ranking: [{ rank: 1, year: 2024, mean_tenths: 220 }],
  };
}

function seasonFields(anomaly: number) {
  return { current: seasonField(anomaly), min: seasonField(anomaly), max: seasonField(anomaly) };
}

export function seasonData(): SeasonStatistics {
  return {
    reference_period: { start_year: 1996, end_year: 2025 },
    season_threshold: 15,
    seasons: {
      winter: seasonFields(-12),
      spring: seasonFields(3),
      summer: seasonFields(14),
      autumn: seasonFields(0),
    },
  };
}

function decadeField(overrides: Partial<DecadeField> = {}): DecadeField {
  return {
    ...freshSummary(),
    n: 700,
    mean_tenths: 95.04,
    standard_deviation_tenths: 72.3,
    anomaly_tenths: -4,
    reliable_years: 9,
    ...overrides,
  };
}

export function decadeData(): DecadeStatistics {
  return {
    reference_period: { start_year: 1996, end_year: 2025 },
    year_threshold: 58,
    decades: [
      {
        decade: 1970,
        from_year: 1979,
        to_year: 1979,
        running: false,
        expected: 72,
        current: decadeField({ n: 70, reliable_years: 1 }),
        min: decadeField({ n: 56, reliable_years: 0 }),
        max: decadeField({ n: 36, reliable_years: 0 }),
      },
      {
        decade: 2020,
        from_year: 2020,
        to_year: 2027,
        running: true,
        expected: 0,
        current: decadeField({ n: 0, mean_tenths: null, anomaly_tenths: 12, reliable_years: 6 }),
        min: decadeField(),
        max: decadeField(),
      },
    ],
  };
}
