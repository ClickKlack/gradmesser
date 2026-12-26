import { describe, expect, it } from 'vitest';
import {
  displayText,
  formatDegrees,
  parseTenths,
  pressKey,
  spokenValue,
  textFromTenths,
  type KeypadKey,
} from '../src/keypad-value';

function type(keys: KeypadKey[]): string {
  return keys.reduce(pressKey, '');
}

describe('pressKey', () => {
  it('tippt −3,7 ohne Handytastatur (SPEC 13.4)', () => {
    const text = type(['3', ',', '7', 'sign']);

    expect(text).toBe('-3,7');
    expect(parseTenths(text)).toBe(-37);
    expect(displayText(text)).toBe('\u22123,7');
    expect(spokenValue(-37)).toBe('Minus 3,7 Grad');
  });

  it('setzt das Vorzeichen auch vor der ersten Ziffer und schaltet es wieder ab', () => {
    expect(type(['sign', '5'])).toBe('-5');
    expect(type(['sign', '5', 'sign'])).toBe('5');
  });

  it('erlaubt höchstens eine Nachkommastelle und zwei Stellen davor', () => {
    expect(type(['1', ',', '2', '3'])).toBe('1,2');
    expect(type(['1', '2', '3'])).toBe('12');
    expect(type(['1', ',', ','])).toBe('1,');
  });

  it('ergänzt eine Null vor dem Komma und ersetzt eine führende Null', () => {
    expect(type([','])).toBe('0,');
    expect(type(['sign', ','])).toBe('-0,');
    expect(type(['0', '7'])).toBe('7');
    expect(type(['sign', '0', '4'])).toBe('-4');
  });

  it('löscht das letzte Zeichen', () => {
    expect(type(['1', ',', '2', 'delete'])).toBe('1,');
    expect(type(['delete'])).toBe('');
  });
});

describe('parseTenths', () => {
  it.each([
    ['6', 60],
    ['0', 0],
    ['-0,5', -5],
    ['60', 600],
    ['-40', -400],
    ['12,3', 123],
  ])('%s → %i', (text, tenths) => {
    expect(parseTenths(text)).toBe(tenths);
  });

  it.each(['', '-', '3,', '61', '-40,1', '99', '1,23'])('%s ist kein gültiger Wert', (text) => {
    expect(parseTenths(text)).toBeNull();
  });
});

describe('Anzeige', () => {
  it.each([
    [-37, '-3,7', '\u22123,7 Grad', 'Minus 3,7 Grad'],
    [0, '0,0', '0,0 Grad', '0,0 Grad'],
    [96, '9,6', '9,6 Grad', '9,6 Grad'],
    [-5, '-0,5', '\u22120,5 Grad', 'Minus 0,5 Grad'],
  ])('%i', (tenths, text, degrees, spoken) => {
    expect(textFromTenths(tenths)).toBe(text);
    expect(formatDegrees(tenths)).toBe(degrees);
    expect(spokenValue(tenths)).toBe(spoken);
  });
});
