import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { downloadCsv, downloadList } from '../src/api/export';
import { deliverFile } from '../src/export/file-delivery';
import { routes } from '../src/router';
import ExportView from '../src/views/ExportView.vue';

vi.mock('../src/api/export', () => ({ downloadCsv: vi.fn(), downloadList: vi.fn() }));
vi.mock('../src/export/file-delivery', () => ({ deliverFile: vi.fn() }));

const csv = { blob: new Blob(['a']), fileName: 'Temperaturen_1979-2026.csv' };

async function render() {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push('/export');
  const wrapper = mount(ExportView, { global: { plugins: [router] } });
  await flushPromises();
  return wrapper;
}

describe('ExportView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    // 31.12. 23:30 UTC ist in Berlin schon 2027.
    vi.setSystemTime(new Date('2026-12-31T23:30:00Z'));
    vi.mocked(downloadCsv).mockReset().mockResolvedValue(csv);
    vi.mocked(downloadList).mockReset().mockResolvedValue(csv);
    vi.mocked(deliverFile).mockReset().mockResolvedValue(undefined);
  });

  afterEach(() => vi.useRealTimers());

  it('bietet alle Jahre und alle Werte an', async () => {
    const wrapper = await render();
    const years = wrapper.get('[data-test="from"]').findAll('option');

    expect(wrapper.get('h1').text()).toBe('Daten exportieren');
    expect(years[0]?.text()).toBe('2027');
    expect(years.at(-1)?.text()).toBe('1979');
    expect((wrapper.get('[data-test="from"]').element as HTMLSelectElement).value).toBe('1979');
    expect((wrapper.get('[data-test="to"]').element as HTMLSelectElement).value).toBe('2027');
    expect(
      wrapper
        .findAll('input[type="checkbox"]')
        .map((box) => (box.element as HTMLInputElement).checked),
    ).toEqual([true, true, true]);
    expect(wrapper.text()).toContain('Abgelesen');
    expect(wrapper.get('[data-test="csv"]').text()).toBe('Als CSV-Datei');
    expect(wrapper.get('[data-test="list"]').text()).toBe('Als Excel-Liste');
  });

  it('lädt die CSV-Datei mit den gewählten Jahren und Werten', async () => {
    const wrapper = await render();

    await wrapper.get('[data-test="from"]').setValue('2000');
    await wrapper.get('[data-test="to"]').setValue('2010');
    await wrapper.get('[data-test="field-min"]').trigger('change');
    await wrapper.get('[data-test="csv"]').trigger('click');
    await flushPromises();

    expect(downloadCsv).toHaveBeenCalledWith({ from: 2000, to: 2010, fields: ['current', 'max'] });
    expect(deliverFile).toHaveBeenCalledWith(csv);
    expect(wrapper.find('[data-test="state"]').exists()).toBe(false);
  });

  it('dreht vertauschte Jahre um und hält die feste Reihenfolge der Werte', async () => {
    const wrapper = await render();

    await wrapper.get('[data-test="from"]').setValue('2020');
    await wrapper.get('[data-test="to"]').setValue('2001');
    await wrapper.get('[data-test="field-current"]').trigger('change');
    await wrapper.get('[data-test="field-current"]').trigger('change');
    await wrapper.get('[data-test="list"]').trigger('click');
    await flushPromises();

    expect(downloadList).toHaveBeenCalledWith({
      from: 2001,
      to: 2020,
      fields: ['current', 'min', 'max'],
    });
  });

  it('verlangt mindestens einen Wert', async () => {
    const wrapper = await render();

    for (const field of ['current', 'min', 'max']) {
      await wrapper.get(`[data-test="field-${field}"]`).trigger('change');
    }

    expect(wrapper.get('[data-test="no-field"]').text()).toBe(
      'Bitte mindestens einen Wert wählen.',
    );
    expect(wrapper.get('[data-test="csv"]').attributes('disabled')).toBeDefined();
    expect(wrapper.get('[data-test="list"]').attributes('disabled')).toBeDefined();
  });

  it('zeigt Fortschritt und Fehler', async () => {
    let fail: (error: Error) => void = () => undefined;
    vi.mocked(downloadList).mockReturnValueOnce(new Promise((_, reject) => (fail = reject)));
    const wrapper = await render();

    await wrapper.get('[data-test="list"]').trigger('click');
    expect(wrapper.get('[data-test="state"]').text()).toBe('Datei wird erstellt …');
    expect(wrapper.get('[data-test="csv"]').attributes('disabled')).toBeDefined();

    fail(new Error('offline'));
    await flushPromises();
    expect(wrapper.get('[data-test="state"]').text()).toBe(
      'Der Export ging gerade nicht. Bitte später noch einmal versuchen.',
    );
  });
});
