import { describe, expect, it, vi } from 'vitest';
import type { ApiClient } from '../src/api/client';
import { fetchSettings, saveAnalysis } from '../src/api/settings';
import { settingsData } from './support/settings-data';

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return { request: vi.fn().mockResolvedValue(result) };
}

describe('Einstellung für Referenzzeitraum und Schwellwert', () => {
  it('speichert beide Werte', async () => {
    const saved = settingsData();
    const api = client(saved);
    const preferences = {
      reference_period: { start_year: 1996, end_year: 2025 },
      year_threshold: 58,
    };

    await expect(saveAnalysis(api, preferences)).resolves.toEqual(saved);
    expect(api.request).toHaveBeenCalledWith('PUT', '/settings/analysis', preferences);
  });

  it.each([
    ['ohne Block', undefined],
    ['ohne Zeitraum', { year_threshold: 58, last_year: 2026 }],
    [
      'Jahr als Text',
      {
        reference_period: { start_year: '1996', end_year: 2025 },
        year_threshold: 58,
        last_year: 2026,
      },
    ],
    [
      'Schwellwert als Kommazahl',
      {
        reference_period: { start_year: 1996, end_year: 2025 },
        year_threshold: 57.5,
        last_year: 2026,
      },
    ],
    [
      'ohne letztes Jahr',
      { reference_period: { start_year: 1996, end_year: 2025 }, year_threshold: 58 },
    ],
  ])('lehnt eine Antwort %s ab', async (_, analysis) => {
    await expect(fetchSettings(client({ ...settingsData(), analysis }))).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });
});
