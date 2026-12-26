import type { DueStatus, LastReading } from './api/due';
import {
  addDays,
  nextReadingDate,
  readingDateForDay,
  readingDateOnOrAfter,
  readingWindow,
} from './calendar';
import type { QueuedReading } from './offline/store';

/**
 * Startbildschirm ohne Netz und mit noch nicht übertragenen Einträgen (SPEC 5.1
 * und 5.6). Dieselbe Rechnung wie DueDates im Backend: Was in der Warteschlange
 * liegt, zählt als erfasst.
 */

const MISSED_DAYS = 30;

export interface HomeStatus extends DueStatus {
  /** Die letzte Ablesung liegt noch auf dem Gerät. */
  lastReadingPending: boolean;
}

function lastOf(base: LastReading | null, queue: QueuedReading[]): [LastReading | null, boolean] {
  let last = base;
  let pending = false;
  for (const { readingDate, request } of queue) {
    if (last === null || readingDate >= last.reading_date) {
      last = {
        reading_date: readingDate,
        read_on: request.read_on,
        reading_time: request.reading_time,
        current_tenths: request.current_tenths,
        min_tenths: request.min_tenths,
        max_tenths: request.max_tenths,
      };
      pending = true;
    }
  }
  return [last, pending];
}

export function deriveDue(base: DueStatus, today: string, queue: QueuedReading[]): HomeStatus {
  const recorded = new Set([...base.recorded, ...queue.map((entry) => entry.readingDate)]);
  const current = readingDateForDay(today);
  const missed: string[] = [];
  for (
    let candidate = readingDateOnOrAfter(addDays(today, -MISSED_DAYS));
    candidate < current;
    candidate = nextReadingDate(candidate)
  ) {
    if (!recorded.has(candidate)) {
      missed.push(candidate);
    }
  }
  const currentOpen = !recorded.has(current);
  const state = current === today ? 'today' : current < today ? 'late' : 'early';
  const sorted = [...queue].sort((a, b) => a.readingDate.localeCompare(b.readingDate));
  const [lastReading, lastReadingPending] = lastOf(base.last_reading, sorted);
  return {
    ...base,
    today,
    open: currentOpen
      ? { reading_date: current, state, window_end: readingWindow(current).end }
      : null,
    missed,
    next: currentOpen ? current : nextReadingDate(current),
    last_reading: lastReading,
    lastReadingPending,
  };
}
