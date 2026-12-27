import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { fetchDecades } from '../src/api/periods';
import { routes } from '../src/router';
import DecadesView from '../src/views/DecadesView.vue';
import { decadeData } from './support/period-data';

vi.mock('../src/api/periods', async (original) => ({
  ...(await original<typeof import('../src/api/periods')>()),
  fetchDecades: vi.fn(),
}));

async function render() {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push('/decades');
  const wrapper = mount(DecadesView, { global: { plugins: [router] } });
  await flushPromises();
  return wrapper;
}

function rows(wrapper: Awaited<ReturnType<typeof render>>) {
  return wrapper
    .get('[data-test="decades"]')
    .findAll('tbody tr')
    .map((row) => row.findAll('th, td').map((cell) => cell.text()));
}

describe('DecadesView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.mocked(fetchDecades).mockReset().mockResolvedValue(decadeData());
  });

  it('zeigt Kennzahlen, Werte mit Anteil und vollständige Jahre', async () => {
    const wrapper = await render();

    expect(wrapper.get('h1').text()).toBe('Jahrzehnte');
    expect(rows(wrapper)).toEqual([
      [
        '70er nur 1979',
        '9,5',
        '22,0',
        '18,0',
        '30,0',
        '7,2',
        '\u22120,4',
        '70 von 72 (97 %)',
        '1 von 1',
      ],
      ['20er läuft noch', '–', '22,0', '18,0', '30,0', '7,2', '+1,2', '0 von 0 (0 %)', '6 von 7'],
    ]);
    expect(wrapper.get('[data-test="hint"]').text()).toContain('gegenüber 1996–2025');
  });

  it('wechselt die Messgröße', async () => {
    const wrapper = await render();
    await wrapper.get('[data-test="field-max"]').trigger('click');

    expect(rows(wrapper)[0]?.[7]).toBe('36 von 72 (50 %)');
    expect(rows(wrapper)[0]?.[8]).toBe('0 von 1');
  });

  it('meldet fehlende Verbindung', async () => {
    vi.mocked(fetchDecades).mockRejectedValue(new Error('offline'));
    const wrapper = await render();

    expect(wrapper.get('[role="alert"]').text()).toContain('Verbindung');
  });
});
