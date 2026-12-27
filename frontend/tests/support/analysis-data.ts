import type { Distribution, DistributionMonth } from '../../src/api/distribution';
import type { Heatmap, HeatmapField } from '../../src/api/heatmap';
import type { Overview } from '../../src/api/overview';

/** Erfundene Werte: 2026 vollständig bis auf eine Lücke, 2027 läuft (14 Stichtage vorbei). */
function heatmapField(offset: number): HeatmapField {
  const full: (number | null)[] = Array.from({ length: 72 }, (_, index) => offset + index);
  const running = Array.from({ length: 72 }, (_, index) => (index < 13 ? offset - index : null));
  full[5] = null;
  return {
    values: [full, running],
    anomalies: [
      full.map((value) => (value === null ? null : value - offset - 30.5)),
      running.map((value, index) => (value === null || index === 0 ? null : -12.25 * index)),
    ],
  };
}

export function heatmapData(): Heatmap {
  return {
    reference_period: { start_year: 1996, end_year: 2025 },
    years: [
      { year: 2026, due: 72 },
      { year: 2027, due: 14 },
    ],
    current: heatmapField(0),
    min: heatmapField(-50),
    max: heatmapField(50),
  };
}

function month(index: number, offset: number): DistributionMonth {
  if (index === 1) {
    return {
      month: 2,
      n: 0,
      min_tenths: null,
      p25_tenths: null,
      median_tenths: null,
      p75_tenths: null,
      max_tenths: null,
      histogram: [],
    };
  }
  return {
    month: index + 1,
    n: 4,
    min_tenths: offset - 25,
    p25_tenths: offset - 7.5,
    median_tenths: offset,
    p75_tenths: offset + 12.5,
    max_tenths: offset + 31,
    histogram: [
      { from_tenths: offset - 30, count: 1 },
      { from_tenths: offset - 20, count: 0 },
      { from_tenths: offset - 10, count: 2 },
      { from_tenths: offset + 30, count: 1 },
    ],
  };
}

export function distributionData(): Distribution {
  const field = (offset: number) => ({
    months: Array.from({ length: 12 }, (_, index) => month(index, offset + 10 * index)),
  });
  return { bin_tenths: 10, current: field(0), min: field(-50), max: field(50) };
}

/** Erfundene Übersicht: 2025 vollständig, 2026 läuft, Februar 2026 mit zu wenigen Werten. */
export function overviewData(): Overview {
  const row = (offset: number, gap: number | null) =>
    Array.from({ length: 12 }, (_, index) => ({
      anomaly_tenths: index === gap ? null : offset + index * 2.5,
      n: index === gap ? 2 : 6,
    }));
  const months = (offset: number) => [row(offset, null), row(offset - 30, 1)];
  const toDate = (mean: number | null, difference: number | null) => ({
    n: 70,
    mean_tenths: mean,
    paired_n: 68,
    paired_mean_tenths: mean,
    previous_mean_tenths: mean === null ? null : mean - 5,
    difference_tenths: difference,
  });
  return {
    reference_period: { start_year: 1996, end_year: 2025 },
    years: [2025, 2026],
    months: { current: months(0), min: months(-10), max: months(10) },
    year_to_date: {
      year: 2026,
      previous_year: 2025,
      current: toDate(105.25, 5),
      min: toDate(52, -12.5),
      max: toDate(null, null),
    },
  };
}
