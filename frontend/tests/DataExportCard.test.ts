import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { downloadAllData } from '../src/api/export';
import DataExportCard from '../src/components/DataExportCard.vue';
import { deliverFile } from '../src/export/file-delivery';

vi.mock('../src/api/export', () => ({ downloadAllData: vi.fn() }));
vi.mock('../src/export/file-delivery', () => ({ deliverFile: vi.fn() }));

const json = { blob: new Blob(['{}']), fileName: 'Gradmesser_2026-12-27.json' };

describe('DataExportCard', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.mocked(downloadAllData).mockReset().mockResolvedValue(json);
    vi.mocked(deliverFile).mockReset().mockResolvedValue(undefined);
  });

  it('lädt alle Daten als JSON', async () => {
    const wrapper = mount(DataExportCard);

    expect(wrapper.get('h2').text()).toBe('Umzug und Sicherung');
    await wrapper.get('[data-test="data-export"]').trigger('click');
    await flushPromises();

    expect(wrapper.get('[data-test="data-export"]').text()).toBe('Alle Daten als JSON');
    expect(deliverFile).toHaveBeenCalledWith(json);
    expect(wrapper.find('[data-test="data-export-state"]').exists()).toBe(false);
  });

  it('zeigt während des Ladens einen Hinweis', async () => {
    vi.mocked(downloadAllData).mockReturnValueOnce(new Promise(() => undefined));
    const wrapper = mount(DataExportCard);

    await wrapper.get('[data-test="data-export"]').trigger('click');

    expect(wrapper.get('[data-test="data-export-state"]').text()).toBe('Datei wird erstellt …');
    expect(wrapper.get('[data-test="data-export"]').attributes('disabled')).toBeDefined();
  });

  it('meldet einen Fehler', async () => {
    vi.mocked(downloadAllData).mockRejectedValueOnce(new Error('403'));
    const wrapper = mount(DataExportCard);

    await wrapper.get('[data-test="data-export"]').trigger('click');
    await flushPromises();

    expect(wrapper.get('[data-test="data-export-state"]').text()).toContain(
      'Der Export ging gerade nicht',
    );
  });
});
