import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent } from 'vue';
import { downloadTables } from '../src/api/export';
import ExportBar from '../src/components/ExportBar.vue';
import { deliverFile } from '../src/export/file-delivery';

vi.mock('../src/api/export', () => ({ downloadTables: vi.fn() }));
vi.mock('../src/export/file-delivery', () => ({ deliverFile: vi.fn() }));

const file = { blob: new Blob(['x']), fileName: 'Rekorde.xlsx' };

function page(inner: string, excel = true) {
  return defineComponent({
    components: { ExportBar },
    data: () => ({ excel }),
    template: `<div class="page">${inner}<ExportBar :excel="excel" /></div>`,
  });
}

const TABLE = `<h1> Rekorde </h1>
  <section class="card"><h2>Höchste HT</h2>
    <table><thead><tr><th>Stichtag</th><th>HT</th></tr></thead>
    <tbody><tr><td>26.12.2026</td><td>7,7</td></tr></tbody></table>
  </section>`;

describe('ExportBar', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.mocked(downloadTables).mockReset().mockResolvedValue(file);
    vi.mocked(deliverFile).mockReset().mockResolvedValue(undefined);
  });

  it('speichert die Tabellen der Seite als Excel', async () => {
    const wrapper = mount(page(TABLE), { attachTo: document.body });

    await wrapper.get('[data-test="export-excel"]').trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="group"]').attributes('aria-label')).toBe(
      'Diese Ansicht exportieren',
    );
    expect(downloadTables).toHaveBeenCalledWith(
      'Rekorde',
      'Rekorde',
      [
        {
          name: 'Höchste HT',
          header_rows: 1,
          rows: [
            ['Stichtag', 'HT'],
            ['26.12.2026', { scaled: 77, decimals: 1 }],
          ],
        },
      ],
      null,
    );
    expect(deliverFile).toHaveBeenCalledWith(file);
    expect(wrapper.find('[data-test="export-state"]').exists()).toBe(false);
  });

  it('nimmt eine Quellenangabe der Seite mit', async () => {
    const wrapper = mount(
      page(`${TABLE}<p data-export-source> Quelle: Deutscher Wetterdienst, eigene Auswertung </p>`),
      { attachTo: document.body },
    );

    await wrapper.get('[data-test="export-excel"]').trigger('click');
    await flushPromises();

    expect(vi.mocked(downloadTables).mock.lastCall?.[3]).toBe(
      'Quelle: Deutscher Wetterdienst, eigene Auswertung',
    );
  });

  it('zeigt während des Erstellens einen Hinweis und sperrt den Knopf', async () => {
    let finish: (value: typeof file) => void = () => undefined;
    vi.mocked(downloadTables).mockReturnValueOnce(new Promise((resolve) => (finish = resolve)));
    const wrapper = mount(page(TABLE));

    await wrapper.get('[data-test="export-excel"]').trigger('click');

    expect(wrapper.get('[data-test="export-state"]').text()).toBe('Datei wird erstellt …');
    expect(wrapper.get('[data-test="export-excel"]').attributes('disabled')).toBeDefined();
    finish(file);
    await flushPromises();
    expect(wrapper.find('[data-test="export-state"]').exists()).toBe(false);
  });

  it('meldet einen Fehler der Schnittstelle', async () => {
    vi.mocked(downloadTables).mockRejectedValueOnce(new Error('422'));
    const wrapper = mount(page(TABLE));

    await wrapper.get('[data-test="export-excel"]').trigger('click');
    await flushPromises();

    expect(wrapper.get('[data-test="export-state"]').text()).toBe(
      'Der Export ging gerade nicht. Bitte später noch einmal versuchen.',
    );
  });

  it('meldet, wenn die Seite keine Tabelle hat, und nimmt sonst einen Ersatztitel', async () => {
    const wrapper = mount(page('<p>nichts</p>'));

    await wrapper.get('[data-test="export-excel"]').trigger('click');
    await flushPromises();

    expect(downloadTables).not.toHaveBeenCalled();
    expect(wrapper.get('[data-test="export-state"]').text()).toContain(
      'Der Export ging gerade nicht',
    );

    const untitled = mount(page('<table><tr><td>1</td></tr></table>'));
    await untitled.get('[data-test="export-excel"]').trigger('click');
    await flushPromises();
    expect(vi.mocked(downloadTables).mock.lastCall?.slice(0, 2)).toEqual([
      'Daten exportieren',
      'Daten_exportieren',
    ]);
  });

  it('meldet außerhalb einer Seite einen Fehler', async () => {
    const wrapper = mount(ExportBar);

    await wrapper.get('[data-test="export-excel"]').trigger('click');

    expect(wrapper.find('[data-test="export-state"]').exists()).toBe(true);
  });

  it('öffnet die Druckansicht und blendet Excel bei Bedarf aus', async () => {
    const print = vi.spyOn(window, 'print').mockImplementation(() => undefined);
    const wrapper = mount(page(TABLE, false));

    expect(wrapper.find('[data-test="export-excel"]').exists()).toBe(false);
    await wrapper.get('[data-test="export-print"]').trigger('click');

    expect(wrapper.get('[data-test="export-print"]').text()).toBe('Drucken');
    expect(print).toHaveBeenCalled();
    print.mockRestore();
  });
});
