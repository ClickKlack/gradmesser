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

const count = new Intl.NumberFormat('de-DE');

/** Anzahl mit Tausenderpunkt, etwa „17.167“. */
export function formatCount(value: number): string {
  return count.format(value);
}

const shortDate = new Intl.DateTimeFormat('de-DE', {
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
  timeZone: 'Europe/Berlin',
});

/** ISO-Datum als „20.07.2007“ für Ranglisten, in denen das Jahr zählt. */
export function formatShortDate(isoDate: string): string {
  const date = parseIsoDate(isoDate);
  const pad = (value: number): string => String(value).padStart(2, '0');
  return `${pad(date.getUTCDate())}.${pad(date.getUTCMonth() + 1)}.${date.getUTCFullYear()}`;
}

/**
 * Formatiert einen Zeitpunkt aus der Datenbank (UTC, „2027-03-14T23:30:00Z“)
 * als Tag in deutscher Ortszeit: „15.03.2027“.
 */
export function formatTimestampDate(timestamp: string): string {
  return shortDate.format(parseTimestamp(timestamp));
}

const shortTime = new Intl.DateTimeFormat('de-DE', {
  hour: '2-digit',
  minute: '2-digit',
  timeZone: 'Europe/Berlin',
});

/** Zeitpunkt aus der Datenbank mit Uhrzeit in Ortszeit: „15.03.2027, 00:30 Uhr“ */
export function formatTimestamp(timestamp: string): string {
  const date = parseTimestamp(timestamp);
  return `${shortDate.format(date)}, ${shortTime.format(date)} Uhr`;
}

/** Uhrzeit eines Zeitpunkts aus der Datenbank in Ortszeit: „20:50“ */
export function formatClockTime(timestamp: string): string {
  return shortTime.format(parseTimestamp(timestamp));
}

function parseTimestamp(timestamp: string): Date {
  const date = new Date(timestamp);
  if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(timestamp) || Number.isNaN(date.getTime())) {
    throw new Error(`Ungültiger Zeitpunkt: ${timestamp}`);
  }
  return date;
}

const monthYear = new Intl.DateTimeFormat('de-DE', {
  month: 'long',
  year: 'numeric',
  timeZone: 'UTC',
});
const monthLong = new Intl.DateTimeFormat('de-DE', { month: 'long', timeZone: 'UTC' });
const monthShort = new Intl.DateTimeFormat('de-DE', { month: 'short', timeZone: 'UTC' });

/** „Dezember 2026“ */
export function formatMonthYear(year: number, month: number): string {
  return monthYear.format(new Date(Date.UTC(year, month - 1, 1)));
}

/** Voller Monatsname, „Juli“. */
export function formatMonthName(month: number): string {
  return monthLong.format(new Date(Date.UTC(2000, month - 1, 1)));
}

/** Kurzname eines Monats für Achsen, „Jan“ bis „Dez“, ohne Punkt. */
export function formatMonthShort(month: number): string {
  return monthShort.format(new Date(Date.UTC(2000, month - 1, 1))).replace('.', '');
}

/** „20.12.“ für die Achse, wenn das Jahr schon im Titel steht. */
export function formatDayMonthShort(isoDate: string): string {
  const [, month, day] = isoDate.split('-').map(Number) as [number, number, number];
  return `${day}.${month}.`;
}

/**
 * Rundet auf ganze Zehntel, die Hälfte weg von null wie Excel und PHP.
 * Math.round allein machte aus −5,5 Zehnteln −5 statt −6.
 */
export function roundTenths(tenths: number): number {
  return Math.sign(tenths) * Math.round(Math.abs(tenths));
}

/**
 * Kommazahl in Zehnteln, etwa ein Mittel, als „−3,7“; gerundet wird erst hier
 * (CLAUDE.md, Kapitel 5).
 */
export function formatMeanDegrees(tenths: number | null): string {
  return formatDegrees(tenths === null ? null : roundTenths(tenths));
}

/** Abweichung mit Vorzeichen: „+1,2“, „−0,8“, „±0,0“. */
export function formatSignedDegrees(tenths: number | null): string {
  if (tenths === null) {
    return '–';
  }
  const rounded = roundTenths(tenths);
  const text = formatDegrees(Math.abs(rounded));
  if (rounded === 0) {
    return `\u00b1${text}`;
  }
  return `${rounded > 0 ? '+' : '\u2212'}${text}`;
}
