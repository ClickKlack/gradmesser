const longDate = new Intl.DateTimeFormat('de-DE', {
  day: 'numeric',
  month: 'long',
  year: 'numeric',
  timeZone: 'UTC',
});

function parseIsoDate(isoDate: string): Date {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(isoDate);
  if (match === null) {
    throw new Error(`Ungültiges Datum: ${isoDate}`);
  }
  const [, year, month, day] = match.map(Number) as [number, number, number, number];
  const date = new Date(Date.UTC(year, month - 1, day));
  if (date.getUTCMonth() !== month - 1 || date.getUTCDate() !== day) {
    throw new Error(`Ungültiges Datum: ${isoDate}`);
  }
  return date;
}

/**
 * Formatiert ein ISO-Datum als „14. März 2027“.
 *
 * Gerechnet wird in UTC, weil Datumswerte ohne Uhrzeit sonst je nach Zeitzone
 * des Geräts auf den Vortag rutschen könnten.
 */
export function formatLongDate(isoDate: string): string {
  return longDate.format(parseIsoDate(isoDate));
}

const dayMonth = new Intl.DateTimeFormat('de-DE', {
  day: 'numeric',
  month: 'long',
  timeZone: 'UTC',
});
const weekdayDayMonth = new Intl.DateTimeFormat('de-DE', {
  weekday: 'long',
  day: 'numeric',
  month: 'long',
  timeZone: 'UTC',
});

/** „20. Dezember“: Stichtage der letzten Wochen brauchen kein Jahr. */
export function formatDayMonth(isoDate: string): string {
  return dayMonth.format(parseIsoDate(isoDate));
}

/** „Freitag, 25. Dezember“ */
export function formatWeekdayDayMonth(isoDate: string): string {
  return weekdayDayMonth.format(parseIsoDate(isoDate));
}

/** Zehntelgrad ohne Einheit für Tabellen, deren Kopf die Einheit nennt: „−3,7“, fehlend „–“. */
export function formatDegrees(tenths: number | null): string {
  return formatTenths(tenths).replace(' °C', '');
}

/** Zehntelgrad als „−3,7 °C“ mit echtem Minuszeichen (SPEC 6.2), fehlender Wert als „–“. */
export function formatTenths(tenths: number | null): string {
  if (tenths === null) {
    return '–';
  }
  const absolute = Math.abs(tenths);
  return `${tenths < 0 ? '\u2212' : ''}${Math.floor(absolute / 10)},${absolute % 10} °C`;
}

const shortDate = new Intl.DateTimeFormat('de-DE', {
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
  timeZone: 'Europe/Berlin',
});

/**
 * Formatiert einen Zeitpunkt aus der Datenbank (UTC, „2027-03-14T23:30:00Z“)
 * als Tag in deutscher Ortszeit: „15.03.2027“.
 */
export function formatTimestampDate(timestamp: string): string {
  const date = new Date(timestamp);
  if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(timestamp) || Number.isNaN(date.getTime())) {
    throw new Error(`Ungültiger Zeitpunkt: ${timestamp}`);
  }
  return shortDate.format(date);
}
