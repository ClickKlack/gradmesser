import { describe, expect, it } from 'vitest';
import { leftOut, periodChartRows, rankRows } from '../src/period-rows';
import { monthOverYearsData, periodYears } from './support/period-data';

describe('Zeilen für Monate und Jahreszeiten', () => {
  it('legt die Mittel der drei Messgrößen je Jahr zusammen', () => {
    const data = monthOverYearsData();
    data.min.years = data.min.years.map((entry) => ({ ...entry, mean_tenths: -5 }));

    expect(periodChartRows(data)[0]).toEqual({
      year: 2024,
      reading_date: '',
      current_tenths: 220,
      min_tenths: -5,
      max_tenths: 220,
    });
  });

  it('nimmt null, wenn einer Messgröße ein Jahr fehlt', () => {
    const data = monthOverYearsData();
    data.max.years = [];

    expect(periodChartRows(data)[3]?.max_tenths).toBeNull();
  });

  it('baut die Rangliste mit Mittel, Zusatz und Anzahl', () => {
    const rows = rankRows(
      [
        { rank: 1, year: 2024, mean_tenths: 220 },
        { rank: 2, year: 1990, mean_tenths: -3.25 },
      ],
      periodYears(),
      (year) => `/year/${year}`,
      (entry) => [`n${entry.n}`],
    );

    expect(rows).toEqual([
      { rank: 1, year: 2024, to: '/year/2024', cells: ['22,0', 'n6', '6'] },
      { rank: 2, year: 1990, to: '/year/1990', cells: ['\u22120,3', '0'] },
    ]);
  });

  it('nennt Jahre mit Werten, die nicht zählen', () => {
    const empty = periodYears()
      .filter((entry) => entry.year === 2024)
      .map((entry) => ({ ...entry, year: 2028, n: 0, reliable: false }));
    const years = [...periodYears(), ...empty];

    expect(leftOut(years).map((entry) => entry.year)).toEqual([2025, 2027]);
  });
});
