const longDate = new Intl.DateTimeFormat('de-DE', {
  day: 'numeric',
  month: 'long',
  year: 'numeric',
  timeZone: 'UTC',
});

/**
 * Formatiert ein ISO-Datum als „14. März 2027“.
 *
 * Gerechnet wird in UTC, weil Datumswerte ohne Uhrzeit sonst je nach Zeitzone
 * des Geräts auf den Vortag rutschen könnten.
 */
export function formatLongDate(isoDate: string): string {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(isoDate);
  if (match === null) {
    throw new Error(`Ungültiges Datum: ${isoDate}`);
  }
  const [, year, month, day] = match.map(Number) as [number, number, number, number];
  const date = new Date(Date.UTC(year, month - 1, day));
  if (date.getUTCMonth() !== month - 1 || date.getUTCDate() !== day) {
    throw new Error(`Ungültiges Datum: ${isoDate}`);
  }
  return longDate.format(date);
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
