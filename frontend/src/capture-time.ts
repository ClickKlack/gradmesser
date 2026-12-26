/**
 * Verschiebt eine Uhrzeit auf der Kontrollseite in 5-Minuten-Schritten (SPEC 5.2).
 * Krumme Zeiten rasten zuerst ein: Aus 16:42 wird früher 16:40, später 16:45.
 * Über Mitternacht geht es nicht hinaus, weil der Stichtag fest ist.
 */
export function shiftTime(time: string, minutes: number): string {
  const match = /^(\d{2}):(\d{2})$/.exec(time);
  if (match === null) {
    throw new Error(`Ungültige Uhrzeit: ${time}`);
  }
  const total = Number(match[1]) * 60 + Number(match[2]);
  const step = Math.abs(minutes);
  const moved =
    minutes < 0 ? Math.ceil(total / step) * step - step : Math.floor(total / step) * step + step;
  const clamped = Math.min(Math.max(moved, 0), 23 * 60 + 55);
  const hours = String(Math.floor(clamped / 60)).padStart(2, '0');
  const rest = String(clamped % 60).padStart(2, '0');
  return `${hours}:${rest}`;
}
