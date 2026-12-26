import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { fetchFrostAndHeat } from '../src/api/records';
import { routes } from '../src/router';
import FrostView from '../src/views/FrostView.vue';
import { frostAndHeat } from './support/records-data';

vi.mock('../src/api/records', async (original) => ({
  ...(await original<typeof import('../src/api/records')>()),
  fetchFrostAndHeat: vi.fn(),
}));

async function render() {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push('/frost');
  const wrapper = mount(FrostView, { global: { plugins: [router] } });
  await flushPromises();
  return wrapper;
}

function rows(wrapper: Awaited<ReturnType<typeof render>>, name: string): string[][] {
  return wrapper
    .get(`[data-test="${name}"]`)
    .findAll('tbody tr')
    .map((row) => row.findAll('th, td').map((cell) => cell.text()));
}

describe('FrostView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.mocked(fetchFrostAndHeat).mockReset().mockResolvedValue(frostAndHeat);
  });

  it('zählt Zeiträume je Jahr und markiert Unsicheres', async () => {
    const wrapper = await render();

    expect(wrapper.get('[data-test="years"] thead').text()).toContain('Frost NT unter 0 °C');
    expect(rows(wrapper, 'years')).toEqual([
      ['2026*', '9', '1', '20', '4', '70'],
      ['1979', '12', '3', '5', '0', '30'],
    ]);
    expect(wrapper.get('[data-test="years"] a').attributes('href')).toBe('/year/2026');
    const lines = wrapper.get('[data-test="years"]').findAll('tbody tr');
    expect(lines[1]?.classes()).toContain('unreliable');
    expect(lines[0]?.classes()).not.toContain('unreliable');
  });

  it('zeigt ersten und letzten Frost je Winter', async () => {
    const wrapper = await render();

    expect(rows(wrapper, 'winters')).toEqual([
      ['2026/27*', '25.11.2026', '05.12.2026', '2'],
      ['1999/00', '–', '–', '0'],
    ]);
  });

  it('nennt die längsten Folgen je Art', async () => {
    const wrapper = await render();

    expect(rows(wrapper, 'runs-frost')).toEqual([['1.', '05.01.1985', '10.02.1985', '8']]);
    expect(wrapper.get('[data-test="runs-frost"] a').attributes('href')).toBe('/day/1985-01-05');
    expect(wrapper.get('[data-test="runs-ice"]').text()).toContain('Keine Werte.');
    expect(rows(wrapper, 'runs-hot')).toEqual([['1.', '25.07.2019', '31.07.2019', '2']]);
  });

  it('meldet einen Ladefehler', async () => {
    vi.mocked(fetchFrostAndHeat).mockRejectedValue(new Error('offline'));
    const wrapper = await render();

    expect(wrapper.find('[role="alert"]').exists()).toBe(true);
  });
});
