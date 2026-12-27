/**
 * Monat der Excel-Liste (SPEC 9.2). Wie beim Versand gilt ohne Auswahl der Vormonat.
 */
export const FIRST_REPORT_YEAR = 1979;

export interface ReportMonth {
  year: number;
  month: number;
}

export function previousMonth(now: Date): ReportMonth {
  return now.getMonth() === 0
    ? { year: now.getFullYear() - 1, month: 12 }
    : { year: now.getFullYear(), month: now.getMonth() };
}

/** Jahre zur Auswahl, das neueste zuerst. */
export function reportYears(now: Date): number[] {
  const years: number[] = [];
  for (let year = now.getFullYear(); year >= FIRST_REPORT_YEAR; year--) {
    years.push(year);
  }
  return years;
}

/** Monate eines Jahres zur Auswahl; im laufenden Jahr nur bis zum aktuellen Monat. */
export function reportMonths(year: number, now: Date): number[] {
  const last = year === now.getFullYear() ? now.getMonth() + 1 : 12;
  return Array.from({ length: last }, (_, index) => index + 1);
}

/** „JJJJ-MM“ wie in der Schnittstelle. */
export function reportMonthValue({ year, month }: ReportMonth): string {
  return `${String(year)}-${String(month).padStart(2, '0')}`;
}

export function reportPreviewUrl(month: ReportMonth): string {
  return `/api/v1/admin/report/preview?month=${reportMonthValue(month)}`;
}
