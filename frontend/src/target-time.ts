import type { TextKey } from './locales/de';

/** Uhrzeit in deutscher Ortszeit, egal wo das Gerät eingestellt ist. */
export interface LocalClock {
  date: string;
  time: string;
  minutes: number;
}

const parts = new Intl.DateTimeFormat('de-DE', {
  timeZone: 'Europe/Berlin',
  year: 'numeric',
  month: '2-digit',
  day: '2-digit',
  hour: '2-digit',
  minute: '2-digit',
  hourCycle: 'h23',
});

export function berlinClock(now: Date): LocalClock {
  const values = Object.fromEntries(
    parts.formatToParts(now).map((part) => [part.type, part.value]),
  );
  const hour = Number(values.hour);
  const minute = Number(values.minute);
  return {
    date: `${values.year}-${values.month}-${values.day}`,
    time: `${values.hour}:${values.minute}`,
    minutes: hour * 60 + minute,
  };
}

function parseTime(time: string): number {
  const match = /^(\d{2}):(\d{2})$/.exec(time);
  if (match === null) {
    throw new Error(`Ungültige Uhrzeit: ${time}`);
  }
  return Number(match[1]) * 60 + Number(match[2]);
}

/** „17 Uhr“, bei krummen Zeiten „16:30 Uhr“. */
export function formatTargetTime(time: string): string {
  const minutes = parseTime(time);
  const hour = Math.floor(minutes / 60);
  return minutes % 60 === 0 ? `${hour} Uhr` : `${time} Uhr`;
}

/** „1 Std. 5 Min.“, „1 Std.“ oder „20 Min.“ */
export function formatDuration(minutes: number): string {
  const hours = Math.floor(minutes / 60);
  const rest = minutes % 60;
  if (hours === 0) {
    return `${rest} Min.`;
  }
  return rest === 0 ? `${hours} Std.` : `${hours} Std. ${rest} Min.`;
}

/**
 * Abstand zur Ablesezeit, minutengenau (SPEC 5.1). Neutral formuliert: Er
 * orientiert nur und sperrt nichts.
 */
export function targetDistance(
  nowMinutes: number,
  targetTime: string,
): { key: TextKey; values: Record<string, string> } {
  const target = formatTargetTime(targetTime);
  const difference = parseTime(targetTime) - nowMinutes;
  if (difference === 0) {
    return { key: 'targetExact', values: { target } };
  }
  const duration = formatDuration(Math.abs(difference));
  return difference > 0
    ? { key: 'targetBefore', values: { duration, target } }
    : { key: 'targetAfter', values: { duration, target } };
}
