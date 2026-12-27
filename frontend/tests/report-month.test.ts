import { describe, expect, it } from 'vitest';
import { previousMonth, reportMonths, reportPreviewUrl, reportYears } from '../src/report-month';

describe('Monat der Excel-Liste', () => {
  it('nimmt den Vormonat, auch über den Jahreswechsel', () => {
    expect(previousMonth(new Date(2027, 0, 2))).toEqual({ year: 2026, month: 12 });
    expect(previousMonth(new Date(2027, 2, 31))).toEqual({ year: 2027, month: 2 });
  });

  it('bietet die Jahre ab 1979, das neueste zuerst', () => {
    const years = reportYears(new Date(2027, 0, 2));

    expect(years[0]).toBe(2027);
    expect(years.at(-1)).toBe(1979);
    expect(years).toHaveLength(49);
  });

  it('bietet im laufenden Jahr keine künftigen Monate', () => {
    const now = new Date(2027, 2, 15);

    expect(reportMonths(2027, now)).toEqual([1, 2, 3]);
    expect(reportMonths(2026, now)).toHaveLength(12);
  });

  it('baut die Adresse mit zweistelligem Monat', () => {
    expect(reportPreviewUrl({ year: 2026, month: 6 })).toBe(
      '/api/v1/admin/report/preview?month=2026-06',
    );
  });
});
