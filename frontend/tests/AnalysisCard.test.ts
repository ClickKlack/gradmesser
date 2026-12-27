import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { updating } from '../src/updating';
import { ApiError } from '../src/api/client';
import { fetchSettings, saveAnalysis } from '../src/api/settings';
import AnalysisCard from '../src/components/AnalysisCard.vue';
import { settingsData } from './support/settings-data';

vi.mock('../src/api/settings', () => ({ fetchSettings: vi.fn(), saveAnalysis: vi.fn() }));

async function render() {
  const wrapper = mount(AnalysisCard);
  await flushPromises();
  return wrapper;
}

type Wrapper = Awaited<ReturnType<typeof render>>;

function options(wrapper: Wrapper, test: string): number[] {
  return wrapper
    .get(`[data-test="${test}"]`)
    .findAll('option')
    .map((option) => Number(option.element.value));
}

function selected(wrapper: Wrapper, test: string): number {
  return Number((wrapper.get(`[data-test="${test}"]`).element as HTMLSelectElement).value);
}

describe('AnalysisCard', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.mocked(fetchSettings).mockReset().mockResolvedValue(settingsData());
    vi.mocked(saveAnalysis).mockReset();
  });

  it('zeigt Zeitraum und Schwellwert in Klartext', async () => {
    const wrapper = await render();

    expect(wrapper.get('[data-test="analysis-period"]').text()).toBe(
      '„Üblich“ ist das Mittel der Jahre 1996 bis 2025.',
    );
    expect(wrapper.get('[data-test="analysis-threshold"]').text()).toContain(
      'ab 58 von 72 Ablesungen (81 %)',
    );
    expect(wrapper.find('form').exists()).toBe(false);
  });

  it('bietet Jahre von 1979 bis zum letzten abgeschlossenen Jahr mit mindestens 10 Jahren', async () => {
    const wrapper = await render();
    await wrapper.get('[data-test="analysis-edit"]').trigger('click');

    const starts = options(wrapper, 'analysis-start');
    expect(starts[0]).toBe(1979);
    expect(starts.at(-1)).toBe(2017);
    const ends = options(wrapper, 'analysis-end');
    expect(ends[0]).toBe(2005);
    expect(ends.at(-1)).toBe(2026);
    expect(selected(wrapper, 'analysis-end')).toBe(2025);
    expect(options(wrapper, 'analysis-threshold-choice')).toEqual([36, 43, 50, 54, 58, 65, 72]);
  });

  it('schiebt das Ende mit, wenn der Beginn zu spät wird', async () => {
    const wrapper = await render();
    await wrapper.get('[data-test="analysis-edit"]').trigger('click');

    await wrapper.get('[data-test="analysis-start"]').setValue('2017');

    expect(selected(wrapper, 'analysis-end')).toBe(2026);
    expect(options(wrapper, 'analysis-end')).toEqual([2026]);
  });

  it('lässt ein passendes Ende stehen', async () => {
    const wrapper = await render();
    await wrapper.get('[data-test="analysis-edit"]').trigger('click');

    await wrapper.get('[data-test="analysis-start"]').setValue('1991');

    expect(selected(wrapper, 'analysis-end')).toBe(2025);
  });

  it('nimmt einen gespeicherten Schwellwert außerhalb der Liste in die Auswahl', async () => {
    vi.mocked(fetchSettings).mockResolvedValue(
      settingsData({
        analysis: {
          reference_period: { start_year: 1981, end_year: 2010 },
          year_threshold: 60,
          last_year: 2026,
        },
      }),
    );
    const wrapper = await render();
    await wrapper.get('[data-test="analysis-edit"]').trigger('click');

    expect(options(wrapper, 'analysis-threshold-choice')).toEqual([36, 43, 50, 54, 58, 60, 65, 72]);
    expect(selected(wrapper, 'analysis-threshold-choice')).toBe(60);
    expect(selected(wrapper, 'analysis-start')).toBe(1981);
  });

  it('speichert die Auswahl und zeigt den neuen Stand', async () => {
    vi.mocked(saveAnalysis).mockResolvedValue(
      settingsData({
        analysis: {
          reference_period: { start_year: 1991, end_year: 2020 },
          year_threshold: 65,
          last_year: 2026,
        },
      }),
    );
    const wrapper = await render();
    await wrapper.get('[data-test="analysis-edit"]').trigger('click');
    await wrapper.get('[data-test="analysis-start"]').setValue('1991');
    await wrapper.get('[data-test="analysis-end"]').setValue('2020');
    await wrapper.get('[data-test="analysis-threshold-choice"]').setValue('65');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(saveAnalysis).toHaveBeenCalledWith(expect.anything(), {
      reference_period: { start_year: 1991, end_year: 2020 },
      year_threshold: 65,
    });
    expect(wrapper.get('[data-test="analysis-period"]').text()).toContain('1991 bis 2020');
    expect(wrapper.get('[role="status"]').text()).toBe(
      'Gespeichert. Alle Auswertungen rechnen jetzt damit.',
    );
  });

  it('setzt auf den Standard zurück, Knopf nur bei Abweichung', async () => {
    const wrapper = await render();
    await wrapper.get('[data-test="analysis-edit"]').trigger('click');
    expect(wrapper.find('[data-test="analysis-default"]').exists()).toBe(false);

    await wrapper.get('[data-test="analysis-start"]').setValue('1979');
    await wrapper.get('[data-test="analysis-threshold-choice"]').setValue('72');
    await wrapper.get('[data-test="analysis-default"]').trigger('click');

    expect(selected(wrapper, 'analysis-start')).toBe(1996);
    expect(selected(wrapper, 'analysis-end')).toBe(2025);
    expect(selected(wrapper, 'analysis-threshold-choice')).toBe(58);
    expect(wrapper.find('[data-test="analysis-default"]').exists()).toBe(false);
  });

  it('bricht ohne Speichern ab', async () => {
    const wrapper = await render();
    await wrapper.get('[data-test="analysis-edit"]').trigger('click');
    await wrapper.get('button.button--secondary').trigger('click');

    expect(wrapper.find('form').exists()).toBe(false);
    expect(saveAnalysis).not.toHaveBeenCalled();
  });

  it('meldet eine abgelehnte Auswahl', async () => {
    vi.mocked(saveAnalysis).mockRejectedValue(new ApiError(422, 'reference_period_invalid'));
    const wrapper = await render();
    await wrapper.get('[data-test="analysis-edit"]').trigger('click');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toBe('Diese Auswahl ist nicht möglich.');
    expect(wrapper.find('form').exists()).toBe(true);
  });

  it('meldet einen abgelehnten Schwellwert ebenso', async () => {
    vi.mocked(saveAnalysis).mockRejectedValue(new ApiError(422, 'year_threshold_invalid'));
    const wrapper = await render();
    await wrapper.get('[data-test="analysis-edit"]').trigger('click');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toBe('Diese Auswahl ist nicht möglich.');
  });

  it('meldet fehlende Verbindung beim Speichern', async () => {
    vi.mocked(saveAnalysis).mockRejectedValue(new Error('offline'));
    const wrapper = await render();
    await wrapper.get('[data-test="analysis-edit"]').trigger('click');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain('Verbindung');
  });

  it('meldet fehlende Verbindung beim Laden und bietet kein Ändern an', async () => {
    vi.mocked(fetchSettings).mockRejectedValue(new Error('offline'));
    const wrapper = await render();

    expect(wrapper.get('[role="alert"]').text()).toContain('Verbindung');
    expect(wrapper.find('[data-test="analysis-edit"]').exists()).toBe(false);
  });
  describe('Während einer Aktualisierung', () => {
    afterEach(() => {
      updating.value = false;
    });

    it('meldet einen Ladefehler nicht zusätzlich zum Hinweis der App', async () => {
      vi.mocked(fetchSettings).mockRejectedValue(new Error('offline'));
      updating.value = true;

      const wrapper = await render();

      expect(wrapper.find('[role="alert"]').exists()).toBe(false);
    });

    it('sagt beim Speichern, dass gleich ein neuer Versuch klappt', async () => {
      vi.mocked(saveAnalysis).mockRejectedValue(
        new ApiError(503, 'updating', { code: 'updating' }),
      );
      const wrapper = await render();
      await wrapper.get('[data-test="analysis-edit"]').trigger('click');
      await wrapper.get('form').trigger('submit');
      await flushPromises();

      expect(wrapper.get('[role="alert"]').text()).toBe(
        'Gradmesser wird gerade aktualisiert. Bitte in einer Minute noch einmal versuchen.',
      );
    });
  });
});
