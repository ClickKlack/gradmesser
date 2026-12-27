import type {
  PeriodComparison,
  PeriodComparisonField,
  SpanFigures,
  YearCell,
  YearComparison,
  YearComparisonField,
} from '../../src/api/comparison';

function cell(year: number, mean: number | null, difference: number | null): YearCell {
  return {
    year,
    mean_tenths: mean,
    n: 6,
    reliable: true,
    running: false,
    difference_tenths: difference,
  };
}

/** Erfundene Monatsmittel 2027 gegen 2026; März 2027 läuft noch. */
function yearField(): YearComparisonField {
  return {
    months: Array.from({ length: 12 }, (_, index) => ({
      month: index + 1,
      reference_mean_tenths: 10 * index,
      years:
        index === 2
          ? [
              { ...cell(2027, 52.5, null), n: 2, reliable: false, running: true },
              cell(2026, 40, 12.5),
            ]
          : [cell(2027, index === 0 ? -15 : null, null), cell(2026, 20 + index, null)],
    })),
    year: [cell(2027, 30.04, null), cell(2026, 95.5, -65.46)],
  };
}

export function yearComparisonData(): YearComparison {
  return {
    years: [2027, 2026],
    reference_period: { start_year: 1996, end_year: 2025 },
    current: yearField(),
    min: yearField(),
    max: yearField(),
  };
}

function figures(mean: number | null, n = 60): SpanFigures {
  return {
    n,
    mean_tenths: mean,
    median_tenths: mean === null ? null : mean + 1,
    standard_deviation_tenths: mean === null ? null : 21.4,
  };
}

function periodField(): PeriodComparisonField {
  return {
    months: Array.from({ length: 12 }, (_, index) => ({
      month: index + 1,
      a: figures(index === 6 ? null : 10 * index, index === 6 ? 0 : 60),
      b: figures(10 * index + 8),
      difference_mean_tenths: index === 6 ? null : 8,
      difference_median_tenths: index === 6 ? null : 8,
    })),
    year: {
      a: figures(88.2, 700),
      b: figures(101.6, 720),
      difference_mean_tenths: 13.4,
      difference_median_tenths: 12,
    },
  };
}

export function periodComparisonData(): PeriodComparison {
  return {
    a: { start_year: 1979, end_year: 1988 },
    b: { start_year: 2016, end_year: 2025 },
    current: periodField(),
    min: periodField(),
    max: periodField(),
  };
}
