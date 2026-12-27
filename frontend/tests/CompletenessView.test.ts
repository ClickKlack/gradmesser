import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { fetchCompleteness } from '../src/api/completeness';
import { routes } from '../src/router';
import CompletenessView from '../src/views/CompletenessView.vue';
import { completenessData } from './support/trend-data';

vi.mock('../src/api/completeness', async (original) => ({
  ...(await original<typeof import('../src/api/completeness')>()),
  fetchCompleteness: vi.fn(),
}));

async function render() {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push('/completeness');
  const wrapper = mount(CompletenessView, { global: { plugins: [router] } });
  await flushPromises();
  return wrapper;
}

describe('CompletenessView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.mocked(fetchCompleteness).mockReset().mockResolvedValue(completenessData());
  });

  it('zeigt je Jahr Erfasstes, Anzahl je Messgröße und Lücken', async () => {
    const wrapper = await render();
    const rows = wrapper
      .get('[data-test="years"]')
      .findAll('tbody tr')
      .map((row) => row.findAll('th, td').map((cell) => cell.text()));

    expect(wrapper.get('h1').text()).toBe('Vollständigkeit');
    const heads = wrapper.get('thead').findAll('tr');
    expect(heads[0]?.findAll('th').map((cell) => cell.text())).toEqual([
      'Jahr',
      'Ablesungen',
      'Anzahl Werte',
      'Fehlende Stichtage',
      'Öffnen',
    ]);
    expect(heads[1]?.findAll('th').map((cell) => cell.text())).toEqual(['Abgelesen', 'NT', 'HT']);
    expect(wrapper.get('[data-test="hint"]').text()).toContain('ab 58 von 72');
    // „läuft noch“ steht in einer eigenen Zeile unter der Jahreszahl.
    expect(rows).toEqual([
      ['2027läuft noch', '2 von 2', '2', '2', '1', 'keine', '›'],
      ['2026', '70 von 72', '70', '69', '57', '28.2., 5.12.', '›'],
    ]);
  });

  it('setzt unvollständige Messgrößen schräg und führt zum Jahr', async () => {
    const wrapper = await render();
    const row = wrapper.get('[data-test="years"]').findAll('tbody tr')[1];

    expect(row?.findAll('td.unreliable').map((cell) => cell.text())).toEqual(['57']);
    expect(row?.get('a').attributes('href')).toBe('/year/2026');
    expect(row?.classes('link-row')).toBe(true);
  });

  it('meldet fehlende Verbindung', async () => {
    vi.mocked(fetchCompleteness).mockRejectedValue(new Error('offline'));
    const wrapper = await render();

    expect(wrapper.get('[role="alert"]').text()).toContain('Verbindung');
  });
});
