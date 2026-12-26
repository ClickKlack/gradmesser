import { describe, expect, it, vi } from 'vitest';
import type { ApiClient } from '../src/api/client';
import { fetchFrostAndHeat, fetchRecords, isFrostAndHeat, isRecords } from '../src/api/records';
import { frostAndHeat, records } from './support/records-data';

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return { request: vi.fn().mockResolvedValue(result) };
}

const warm = records.fields.current.warm[0];
const range = records.range.largest[0];
const jump = records.jumps.rises[0];
const year = frostAndHeat.years[0];
const winter = frostAndHeat.winters[0];
const run = frostAndHeat.runs.frost[0];

describe('Rekorde laden', () => {
  it('lädt alle Monate oder einen Monat', async () => {
    const api = client(records);

    await expect(fetchRecords(api, null)).resolves.toEqual(records);
    expect(api.request).toHaveBeenLastCalledWith('GET', '/statistics/records');
    await fetchRecords(api, 7);
    expect(api.request).toHaveBeenLastCalledWith('GET', '/statistics/records?month=7');
  });

  it('lädt Frost und Hitze', async () => {
    const api = client(frostAndHeat);

    await expect(fetchFrostAndHeat(api)).resolves.toEqual(frostAndHeat);
    expect(api.request).toHaveBeenCalledWith('GET', '/statistics/frost');
  });

  it('verwirft falsche Antworten', async () => {
    await expect(fetchRecords(client(frostAndHeat), null)).rejects.toMatchObject({
      code: 'unexpected_response',
    });
    await expect(fetchFrostAndHeat(client(records))).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });
});

describe('Prüfung der Rekorde', () => {
  const withField = (change: object) => ({
    ...records,
    fields: { ...records.fields, max: { ...records.fields.max, ...change } },
  });

  it.each([
    ['kein Objekt', null],
    ['Monat als Text', { ...records, month: '7' }],
    ['Messgröße fehlt', { ...records, fields: { current: records.fields.current } }],
    ['Anzahl fehlt', withField({ n: null })],
    ['Rang als Text', withField({ warm: [{ ...warm, rank: '1' }] })],
    ['ohne Datum', withField({ cold: [{ ...warm, reading_date: '15.01.1987' }] })],
    ['Wert als Kommazahl', withField({ warm: [{ ...warm, value_tenths: 1.5 }] })],
    [
      'Spanne ohne NT',
      { ...records, range: { ...records.range, largest: [{ ...range, min_tenths: null }] } },
    ],
    [
      'Spanne ohne HT',
      { ...records, range: { ...records.range, largest: [{ ...range, max_tenths: '1' }] } },
    ],
    ['Spanne ohne Anzahl', { ...records, range: { largest: [] } }],
    [
      'Sprung ohne Vorher',
      { ...records, jumps: { ...records.jumps, rises: [{ ...jump, from_date: null }] } },
    ],
    [
      'Sprung ohne Wert vorher',
      { ...records, jumps: { ...records.jumps, drops: [{ ...jump, from_tenths: null }] } },
    ],
    [
      'Sprung ohne Wert nachher',
      { ...records, jumps: { ...records.jumps, drops: [{ ...jump, to_tenths: 'x' }] } },
    ],
    ['Sprünge ohne Anzahl', { ...records, jumps: { rises: [], drops: [] } }],
    ['Sprünge fehlen', { ...records, jumps: null }],
  ])('verwirft %s', (_label, data) => {
    expect(isRecords(data)).toBe(false);
  });

  it('nimmt einen Monat an', () => {
    expect(isRecords({ ...records, month: 12 })).toBe(true);
  });
});

describe('Prüfung von Frost und Hitze', () => {
  it.each([
    ['kein Objekt', 'x'],
    ['Jahr ohne Frost', { ...frostAndHeat, years: [{ ...year, frost: null }] }],
    ['Jahr ohne Ablesungen', { ...frostAndHeat, years: [{ ...year, readings: '70' }] }],
    ['belastbar fehlt', { ...frostAndHeat, years: [{ ...year, reliable: 1 }] }],
    ['läuft fehlt', { ...frostAndHeat, years: [{ ...year, running: null }] }],
    ['Winter ohne Startjahr', { ...frostAndHeat, winters: [{ ...winter, start_year: null }] }],
    ['Winter mit falschem Datum', { ...frostAndHeat, winters: [{ ...winter, first_frost: 'x' }] }],
    ['Winter ohne letzten Frost', { ...frostAndHeat, winters: [{ ...winter, last_frost: 1 }] }],
    ['Winter ohne Anzahl', { ...frostAndHeat, winters: [{ ...winter, frost: null }] }],
    ['Winter ohne Ablesungen', { ...frostAndHeat, winters: [{ ...winter, readings: null }] }],
    ['Winter läuft fehlt', { ...frostAndHeat, winters: [{ ...winter, running: 'ja' }] }],
    [
      'Folge ohne Ende',
      { ...frostAndHeat, runs: { ...frostAndHeat.runs, hot: [{ ...run, end: null }] } },
    ],
    [
      'Folge ohne Länge',
      { ...frostAndHeat, runs: { ...frostAndHeat.runs, hot: [{ ...run, length: 'x' }] } },
    ],
    [
      'Folge ohne Rang',
      { ...frostAndHeat, runs: { ...frostAndHeat.runs, ice: [{ ...run, rank: null }] } },
    ],
    [
      'Folge ohne Anfang',
      { ...frostAndHeat, runs: { ...frostAndHeat.runs, ice: [{ ...run, start: 1 }] } },
    ],
    ['Art fehlt', { ...frostAndHeat, runs: { frost: [] } }],
    ['Folgen fehlen', { ...frostAndHeat, runs: null }],
  ])('verwirft %s', (_label, data) => {
    expect(isFrostAndHeat(data)).toBe(false);
  });
});
