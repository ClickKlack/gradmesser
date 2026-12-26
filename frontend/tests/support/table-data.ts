import type {
  DayTable,
  MonthTable,
  TableCell,
  YearListField,
  YearTable,
} from '../../src/api/tables';

/** Erfundene Zelle; Werte in Zehntelgrad wie vom Backend. */
export function cell(
  year: number,
  value: number | null,
  extra: Partial<TableCell> = {},
): TableCell {
  return {
    year,
    value,
    n: value === null ? 0 : 6,
    reliable: true,
    anomaly: value === null ? null : value - 100,
    warmest: false,
    coldest: false,
    ...extra,
  };
}

export const monthTable: MonthTable = {
  view: 'months',
  from: 2024,
  to: 2026,
  running_year: 2026,
  reference_period: { start_year: 1996, end_year: 2025 },
  metric: 'current',
  statistic: 'mean',
  rows: Array.from({ length: 12 }, (_, index) => ({
    month: index + 1,
    cells: [
      cell(2024, 224, { coldest: true }),
      cell(2025, 251.5, { warmest: true }),
      cell(2026, index === 11 ? 12 : null, { n: index === 11 ? 2 : 0, reliable: false }),
    ],
    total: { value: 230, n: 14 },
    usual: { value: 219, n: 180 },
  })),
  year_row: {
    cells: [cell(2024, 101), cell(2025, -5.5), cell(2026, null, { reliable: false })],
    total: { value: 50, n: 150 },
    usual: { value: 95, n: 2100 },
  },
};

export const dayTable: DayTable = {
  view: 'days',
  from: 2024,
  to: 2026,
  running_year: 2026,
  reference_period: { start_year: 1996, end_year: 2025 },
  metric: 'min',
  rows: Array.from({ length: 72 }, (_, index) => ({
    month: Math.floor(index / 6) + 1,
    slot: (index % 6) + 1,
    cells: [cell(2024, -12), cell(2025, 34), cell(2026, null)],
    total: { value: 11, n: 2 },
    usual: { value: 20, n: 30 },
  })),
};

function field(mean: number | null, reliable = true): YearListField {
  return {
    n: 72,
    mean_tenths: mean,
    median_tenths: 100,
    min_tenths: -85,
    max_tenths: 312,
    reliable,
  };
}

export const yearTable: YearTable = {
  view: 'years',
  from: 2025,
  to: 2026,
  running_year: 2026,
  reference_period: { start_year: 1996, end_year: 2025 },
  rows: [
    {
      year: 2026,
      readings: 70,
      frost: 9,
      hot: 1,
      current: field(110, false),
      min: field(60, false),
      max: field(150, false),
    },
    {
      year: 2025,
      readings: 72,
      frost: 12,
      hot: 0,
      current: field(105),
      min: field(55),
      max: field(148),
    },
  ],
};
