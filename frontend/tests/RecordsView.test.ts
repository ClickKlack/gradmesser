import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { fetchRecords } from '../src/api/records';
import { routes } from '../src/router';
import RecordsView from '../src/views/RecordsView.vue';
import { records } from './support/records-data';

vi.mock('../src/api/records', async (original) => ({
  ...(await original<typeof import('../src/api/records')>()),
  fetchRecords: vi.fn(),
}));

async function render(path = '/records') {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push(path);
  const wrapper = mount(RecordsView, { global: { plugins: [router] } });
  await flushPromises();
  return { wrapper, router };
}

function rows(wrapper: Awaited<ReturnType<typeof render>>['wrapper'], name: string): string[][] {
  return wrapper
    .get(`[data-test="${name}"]`)
    .findAll('tbody tr')
    .map((row) => row.findAll('th, td').map((cell) => cell.text()));
}

describe('RecordsView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.mocked(fetchRecords).mockReset().mockResolvedValue(records);
  });

  it('zeigt die wärmsten und kältesten Stichtagswerte mit geteiltem Rang', async () => {
    const { wrapper } = await render();

    expect(fetchRecords).toHaveBeenCalledWith(expect.anything(), null);
    expect(rows(wrapper, 'warm')).toEqual([
      ['1.', '20.08.2011', '34,1', '›'],
      ['2.', '10.08.2003', '33,6', '›'],
      ['2.', '25.07.2019', '33,6', '›'],
    ]);
    expect(rows(wrapper, 'cold')).toEqual([['1.', '10.01.1985', '\u221216,7', '›']]);
    expect(wrapper.get('[data-test="warm"] a').attributes('href')).toBe('/day/2011-08-20');
    expect(wrapper.get('[data-test="basis"]').text()).toBe(
      'Aus 120 Ablesungen. Gleiche Werte teilen sich den Rang. Alle Werte in °C',
    );
  });

  it('zeigt Spanne und Sprünge', async () => {
    const { wrapper } = await render();

    expect(rows(wrapper, 'range')).toEqual([['1.', '20.08.2011', '28,4', '21,4', '49,8', '›']]);
    expect(rows(wrapper, 'rises')).toEqual([
      ['1.', '05.01.2010', '31.12.2009: \u22129,5', '5,0', '+14,5', '›'],
    ]);
    expect(wrapper.get('[data-test="drops"]').text()).toContain('Keine Werte.');
  });

  it('wechselt die Messgröße über die Adresse', async () => {
    const { wrapper, router } = await render();

    await wrapper.get('[data-test="field-max"]').trigger('click');
    await flushPromises();

    expect(router.currentRoute.value.query.field).toBe('max');
    expect(rows(wrapper, 'warm')[0]).toEqual(['1.', '20.08.2011', '49,8', '›']);
    expect(fetchRecords).toHaveBeenCalledTimes(1);
  });

  it('lädt einen Monat und kehrt zu allen Monaten zurück', async () => {
    vi.mocked(fetchRecords).mockResolvedValue({ ...records, month: 7 });
    const { wrapper, router } = await render('/records?month=7&field=min');

    expect(fetchRecords).toHaveBeenLastCalledWith(expect.anything(), 7);
    expect((wrapper.get('[data-test="pick-month"]').element as HTMLSelectElement).value).toBe('7');
    expect(wrapper.get('[data-test="field-min"]').attributes('aria-pressed')).toBe('true');
    expect(wrapper.get('[data-test="basis"]').text()).toContain('Aus 120 Ablesungen im Juli.');

    await wrapper.get('[data-test="pick-month"]').setValue('');
    await flushPromises();

    expect(router.currentRoute.value.query.month).toBeUndefined();
    expect(fetchRecords).toHaveBeenLastCalledWith(expect.anything(), null);
  });

  it('nimmt ungültige Angaben in der Adresse nicht ernst', async () => {
    const { wrapper } = await render('/records?month=13&field=mittel');

    expect(fetchRecords).toHaveBeenLastCalledWith(expect.anything(), null);
    expect(wrapper.get('[data-test="field-current"]').attributes('aria-pressed')).toBe('true');
  });

  it('meldet einen Ladefehler', async () => {
    vi.mocked(fetchRecords).mockRejectedValue(new Error('offline'));
    const { wrapper } = await render();

    expect(wrapper.find('[role="alert"]').exists()).toBe(true);
  });

  it('verwirft eine verspätete Antwort', async () => {
    let finish: (value: typeof records) => void = () => undefined;
    vi.mocked(fetchRecords)
      .mockReturnValueOnce(new Promise((resolve) => (finish = resolve)))
      .mockRejectedValueOnce(new Error('alt'))
      .mockResolvedValue({ ...records, month: 2 });
    const { wrapper, router } = await render();

    await router.replace({ query: { month: '1' } });
    await flushPromises();
    await router.replace({ query: { month: '2' } });
    await flushPromises();
    finish(records);
    await flushPromises();

    expect(wrapper.find('[role="alert"]').exists()).toBe(false);
    expect(wrapper.get('[data-test="basis"]').text()).toContain('im Februar');
  });
});
