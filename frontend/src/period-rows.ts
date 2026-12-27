import type { YearRow } from './api/history';
import type { PeriodYear, RankEntry } from './api/periods';
import type { PerField } from './api/statistics';
import type { YearRankRow } from './components/YearRankTable.vue';
import { formatMeanDegrees } from './format';

/** Mittel je Jahr aller drei Messgrößen als Zeilen für das Diagramm über die Jahre. */
export function periodChartRows(fields: PerField<{ years: PeriodYear[] }>): YearRow[] {
  return fields.current.years.map((entry, index) => ({
    year: entry.year,
    reading_date: '',
    current_tenths: entry.mean_tenths,
    min_tenths: fields.min.years[index]?.mean_tenths ?? null,
    max_tenths: fields.max.years[index]?.mean_tenths ?? null,
  }));
}

/** Rangliste mit Mittel und Zahl der Werte; die Zeile führt zu $link(Jahr). */
export function rankRows<T extends PeriodYear>(
  ranking: RankEntry[],
  years: T[],
  link: (year: number) => string,
  extra: (entry: T) => string[] = () => [],
): YearRankRow[] {
  const byYear = new Map(years.map((entry) => [entry.year, entry]));
  return ranking.map((rank) => {
    const entry = byYear.get(rank.year);
    return {
      rank: rank.rank,
      year: rank.year,
      to: link(rank.year),
      cells: [
        formatMeanDegrees(rank.mean_tenths),
        ...(entry === undefined ? [] : extra(entry)),
        String(entry?.n ?? 0),
      ],
    };
  });
}

/** Jahre, die nicht in der Rangliste stehen, mit Grund. */
export function leftOut(years: PeriodYear[]): PeriodYear[] {
  return years.filter((entry) => entry.n > 0 && (!entry.reliable || entry.running));
}
