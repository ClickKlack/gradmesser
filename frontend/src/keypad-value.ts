/**
 * Eingabe am eigenen Ziffernblock (SPEC 5.2). Der Text hält, was getippt wurde,
 * etwa „-3,7“; gerechnet wird in ganzen Zehntelgrad.
 */

export type KeypadKey =
  '0' | '1' | '2' | '3' | '4' | '5' | '6' | '7' | '8' | '9' | ',' | 'sign' | 'delete';

export const LOWEST_TENTHS = -400;
export const HIGHEST_TENTHS = 600;
const MINUS = '\u2212';

export function pressKey(text: string, key: KeypadKey): string {
  const negative = text.startsWith('-');
  const digits = negative ? text.slice(1) : text;
  if (key === 'sign') {
    return negative ? digits : `-${digits}`;
  }
  if (key === 'delete') {
    return text.slice(0, -1);
  }
  if (key === ',') {
    return digits.includes(',') ? text : `${text}${digits === '' ? '0' : ''},`;
  }
  const [whole = '', fraction] = digits.split(',');
  // Höchstens eine Nachkommastelle und zwei Stellen davor: mehr gibt −40 bis +60 nicht her.
  if (fraction !== undefined ? fraction.length >= 1 : whole.length >= 2) {
    return text;
  }
  const next = whole === '0' && fraction === undefined ? key : `${digits}${key}`;
  return negative ? `-${next}` : next;
}

/** Zehntelgrad oder null, solange die Eingabe kein gültiger Wert ist. „6“ gilt als 6,0. */
export function parseTenths(text: string): number | null {
  const match = /^(-?)(\d{1,2})(?:,(\d))?$/.exec(text);
  if (match === null) {
    return null;
  }
  const [, sign = '', whole = '', fraction = '0'] = match;
  const tenths = Number(whole) * 10 + Number(fraction);
  const value = sign === '-' ? -tenths : tenths;
  return value >= LOWEST_TENTHS && value <= HIGHEST_TENTHS ? value : null;
}

/** Text im Wertfeld mit echtem Minuszeichen. */
export function displayText(text: string): string {
  return text.replace('-', MINUS);
}

/** Zehntelgrad wieder als Eingabetext, zum Korrigieren eines Werts. */
export function textFromTenths(tenths: number): string {
  const absolute = Math.abs(tenths);
  return `${tenths < 0 ? '-' : ''}${Math.floor(absolute / 10)},${absolute % 10}`;
}

/** „9,6 Grad“, „−3,7 Grad“: so steht es in Rückfragen. */
export function formatDegrees(tenths: number): string {
  const absolute = Math.abs(tenths);
  return `${tenths < 0 ? MINUS : ''}${Math.floor(absolute / 10)},${absolute % 10} Grad`;
}

/** Klartext unter der Zahl, damit das Vorzeichen nicht übersehen wird: „Minus 3,7 Grad“. */
export function spokenValue(tenths: number): string {
  const absolute = Math.abs(tenths);
  const number = `${Math.floor(absolute / 10)},${absolute % 10} Grad`;
  return tenths < 0 ? `Minus ${number}` : number;
}
