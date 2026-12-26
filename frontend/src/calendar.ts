/**
 * Stichtage im Browser: 5., 10., 15., 20., 25. und Monatsletzter (SPEC 4).
 * Gerechnet wird in UTC, damit kein Datum je nach Zeitzone auf den Vortag rutscht.
 */

const SLOT_DAYS = [5, 10, 15, 20, 25];

function parse(isoDate: string): Date {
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

function iso(date: Date): string {
  return date.toISOString().slice(0, 10);
}

function lastDay(year: number, monthIndex: number): number {
  return new Date(Date.UTC(year, monthIndex + 1, 0)).getUTCDate();
}

function isReadingDay(date: Date): boolean {
  const day = date.getUTCDate();
  return SLOT_DAYS.includes(day) || day === lastDay(date.getUTCFullYear(), date.getUTCMonth());
}

/** Der Stichtag davor, etwa vor dem 5. März der Monatsletzte im Februar. */
export function previousReadingDate(isoDate: string): string {
  const date = parse(isoDate);
  do {
    date.setUTCDate(date.getUTCDate() - 1);
  } while (!isReadingDay(date));
  return iso(date);
}

/** Der Stichtag danach, etwa nach dem 25. der Monatsletzte. */
export function nextReadingDate(isoDate: string): string {
  const date = parse(isoDate);
  do {
    date.setUTCDate(date.getUTCDate() + 1);
  } while (!isReadingDay(date));
  return iso(date);
}

const DAY = 86_400_000;

function dayNumber(isoDate: string): number {
  return parse(isoDate).getTime() / DAY;
}

function fromDayNumber(day: number): string {
  return iso(new Date(day * DAY));
}

/**
 * Zeitfenster eines Stichtags (SPEC 4): von der Mitte zum vorigen bis zur Mitte
 * zum nächsten Stichtag. Der Tag genau in der Mitte zählt zum früheren.
 */
export function readingWindow(isoDate: string): { start: string; end: string } {
  const day = dayNumber(isoDate);
  const previous = dayNumber(previousReadingDate(isoDate));
  const next = dayNumber(nextReadingDate(isoDate));
  return {
    start: fromDayNumber(Math.floor((previous + day) / 2) + 1),
    end: fromDayNumber(Math.floor((day + next) / 2)),
  };
}

/**
 * Erster Tag des Zeitraums, den NT und HT abdecken: der Tag nach dem vorigen
 * Stichtag (SPEC 4). Für „seit dem 21. Dezember“.
 */
export function periodStart(isoDate: string): string {
  const date = parse(previousReadingDate(isoDate));
  date.setUTCDate(date.getUTCDate() + 1);
  return iso(date);
}

/** Tag n Tage vor oder nach dem Datum. */
export function addDays(isoDate: string, days: number): string {
  return fromDayNumber(dayNumber(isoDate) + days);
}

/** Der Stichtag selbst oder der nächste danach. */
export function readingDateOnOrAfter(isoDate: string): string {
  return isReadingDay(parse(isoDate)) ? isoDate : nextReadingDate(isoDate);
}

/** Stichtag, in dessen Zeitfenster der Tag liegt (SPEC 4). */
export function readingDateForDay(isoDate: string): string {
  const candidate = readingDateOnOrAfter(isoDate);
  return isoDate < readingWindow(candidate).start ? previousReadingDate(candidate) : candidate;
}

/** Monat und Slot 1 bis 6, wie die Datenbank sie führt. */
export function slotOf(readingDate: string): { month: number; slot: number } {
  const date = parse(readingDate);
  const index = SLOT_DAYS.indexOf(date.getUTCDate());
  return { month: date.getUTCMonth() + 1, slot: index === -1 ? 6 : index + 1 };
}

/** Die sechs Stichtage eines Monats, Monat 1 bis 12. */
export function readingDatesOfMonth(year: number, month: number): string[] {
  const prefix = `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}-`;
  const days = [...SLOT_DAYS, lastDay(year, month - 1)];
  return days.map((day) => prefix + String(day).padStart(2, '0'));
}

/** Monat davor oder danach als „JJJJ-MM“. */
export function shiftMonth(yearMonth: string, months: number): string {
  const [year, month] = yearMonth.split('-').map(Number) as [number, number];
  const date = new Date(Date.UTC(year, month - 1 + months, 1));
  return date.toISOString().slice(0, 7);
}
