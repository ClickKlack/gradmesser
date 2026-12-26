import { describe, expect, it, vi } from 'vitest';
import type { ApiClient } from '../src/api/client';
import {
  fetchDayTable,
  fetchMonthTable,
  fetchYearTable,
  isDayTable,
  isMonthTable,
  isYearTable,
  type TableRequest,
} from '../src/api/tables';
import { dayTable, monthTable, yearTable } from './support/table-data';

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return { request: vi.fn().mockResolvedValue(result) };
}

const request: TableRequest = { metric: 'max', statistic: 'median', from: 1979, to: 2026 };
const firstRow = monthTable.rows[0];
if (firstRow === undefined) {
  throw new Error('Testdaten ohne Zeile');
}

describe('Zahlentabellen laden', () => {
  it('lädt T1 mit Messwert, Monatswert und Jahren', async () => {
    const api = client(monthTable);

    await expect(fetchMonthTable(api, request)).resolves.toEqual(monthTable);
    expect(api.request).toHaveBeenCalledWith(
      'GET',
      '/tables/months?metric=max&statistic=median&from=1979&to=2026',
    );
  });

  it('lädt T2 und T3', async () => {
    const days = client(dayTable);
    const years = client(yearTable);

    await expect(fetchDayTable(days, request)).resolves.toEqual(dayTable);
    await expect(fetchYearTable(years, request)).resolves.toEqual(yearTable);
    expect(days.request.mock.lastCall?.[1]).toMatch(/^\/tables\/days\?/);
    expect(years.request.mock.lastCall?.[1]).toMatch(/^\/tables\/years\?/);
  });

  it('verwirft eine Antwort in falscher Form', async () => {
    await expect(fetchMonthTable(client(dayTable), request)).rejects.toMatchObject({
      code: 'unexpected_response',
    });
    await expect(fetchDayTable(client(null), request)).rejects.toMatchObject({
      code: 'unexpected_response',
    });
    await expect(fetchYearTable(client(monthTable), request)).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });
});

describe('Prüfung der Antworten', () => {
  const cell = firstRow.cells[0];

  it.each([
    ['kein Objekt', 'x'],
    ['unbekannter Messwert', { ...monthTable, metric: 'mittel' }],
    ['unbekannter Monatswert', { ...monthTable, statistic: 'mode' }],
    ['Zeitraum als Text', { ...monthTable, from: '2024' }],
    ['laufendes Jahr als Text', { ...monthTable, running_year: '2026' }],
    ['ohne Referenz', { ...monthTable, reference_period: null }],
    ['Referenz ohne Ende', { ...monthTable, reference_period: { start_year: 1996 } }],
    ['Zeile ohne Monat', { ...monthTable, rows: [{ ...firstRow, month: undefined }] }],
    ['Zeile ohne Gesamt', { ...monthTable, rows: [{ ...firstRow, total: null }] }],
    ['Üblich ohne Anzahl', { ...monthTable, rows: [{ ...firstRow, usual: { value: 1 } }] }],
    ['Zellen kein Feld', { ...monthTable, rows: [{ ...firstRow, cells: null }] }],
    [
      'Zelle ohne Jahr',
      { ...monthTable, rows: [{ ...firstRow, cells: [{ ...cell, year: 1.5 }] }] },
    ],
    ['Wert als Text', { ...monthTable, rows: [{ ...firstRow, cells: [{ ...cell, value: '1' }] }] }],
    [
      'belastbar fehlt',
      { ...monthTable, rows: [{ ...firstRow, cells: [{ ...cell, reliable: 1 }] }] },
    ],
    [
      'Abweichung fehlt',
      { ...monthTable, rows: [{ ...firstRow, cells: [{ ...cell, anomaly: undefined }] }] },
    ],
    [
      'wärmstes fehlt',
      { ...monthTable, rows: [{ ...firstRow, cells: [{ ...cell, warmest: 'ja' }] }] },
    ],
    [
      'kältestes fehlt',
      { ...monthTable, rows: [{ ...firstRow, cells: [{ ...cell, coldest: null }] }] },
    ],
    ['Jahreszeile fehlt', { ...monthTable, year_row: null }],
  ])('T1 verworfen: %s', (_label, data) => {
    expect(isMonthTable(data)).toBe(false);
  });

  it('T2 braucht Slot und Messwert', () => {
    const row = dayTable.rows[0];
    expect(isDayTable(dayTable)).toBe(true);
    expect(isDayTable({ ...dayTable, rows: [{ ...row, slot: null }] })).toBe(false);
    expect(isDayTable({ ...dayTable, rows: [{ ...row, month: '1' }] })).toBe(false);
    expect(isDayTable({ ...dayTable, metric: 'mean' })).toBe(false);
    expect(isDayTable({ ...dayTable, view: 'months' })).toBe(false);
    expect(isDayTable({ ...dayTable, to: null })).toBe(false);
  });

  it.each([
    ['ohne Ablesungen', { readings: null }],
    ['Frost als Text', { frost: '1' }],
    ['Hitze fehlt', { hot: undefined }],
    ['Jahr fehlt', { year: undefined }],
    ['Messgröße fehlt', { max: undefined }],
    ['Median als Text', { min: { ...yearTable.rows[1]?.min, median_tenths: '1' } }],
    ['Mittel als Text', { min: { ...yearTable.rows[1]?.min, mean_tenths: '1' } }],
    ['Tiefster als Text', { min: { ...yearTable.rows[1]?.min, min_tenths: '1' } }],
    ['Höchster als Text', { min: { ...yearTable.rows[1]?.min, max_tenths: '1' } }],
    ['Anzahl fehlt', { min: { ...yearTable.rows[1]?.min, n: null } }],
    ['belastbar fehlt', { min: { ...yearTable.rows[1]?.min, reliable: 'ja' } }],
  ])('T3 verworfen: %s', (_label, change) => {
    expect(isYearTable(yearTable)).toBe(true);
    expect(isYearTable({ ...yearTable, rows: [{ ...yearTable.rows[1], ...change }] })).toBe(false);
  });

  it('T3 verwirft einen falschen Kopf', () => {
    expect(isYearTable({ ...yearTable, view: 'days' })).toBe(false);
    expect(isYearTable({ ...yearTable, rows: 'x' })).toBe(false);
    expect(isYearTable(null)).toBe(false);
  });
});
