import { enableAutoUnmount, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import ReportCard from '../src/components/ReportCard.vue';

function options(wrapper: ReturnType<typeof mount>, select: string): string[] {
  return wrapper.findAll(`[data-test="${select}"] option`).map((option) => option.text());
}

describe('ReportCard', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date(2027, 2, 15, 9, 0));
  });

  afterEach(() => vi.useRealTimers());

  it('bietet den Vormonat in zwei Auswahlfeldern an', () => {
    const wrapper = mount(ReportCard);

    expect(wrapper.get('h2').text()).toBe('Monatsliste');
    expect((wrapper.get('[data-test="report-month"]').element as HTMLSelectElement).value).toBe(
      '2',
    );
    expect((wrapper.get('[data-test="report-year"]').element as HTMLSelectElement).value).toBe(
      '2027',
    );
    expect(options(wrapper, 'report-month')).toEqual(['Januar', 'Februar', 'März']);
    const link = wrapper.get('[data-test="report-preview"]');
    expect(link.text()).toBe('Vorschau herunterladen');
    expect(link.attributes('href')).toBe('/api/v1/admin/report/preview?month=2027-02');
    expect(link.attributes('download')).toBeDefined();
  });

  it('folgt Monat und Jahr', async () => {
    const wrapper = mount(ReportCard);

    await wrapper.get('[data-test="report-year"]').setValue('2025');
    expect(options(wrapper, 'report-month')).toHaveLength(12);
    await wrapper.get('[data-test="report-month"]').setValue('11');

    expect(wrapper.get('[data-test="report-preview"]').attributes('href')).toContain(
      'month=2025-11',
    );
  });

  it('springt im laufenden Jahr auf den letzten möglichen Monat', async () => {
    const wrapper = mount(ReportCard);

    await wrapper.get('[data-test="report-year"]').setValue('2026');
    await wrapper.get('[data-test="report-month"]').setValue('12');
    await wrapper.get('[data-test="report-year"]').setValue('2027');

    expect(wrapper.get('[data-test="report-preview"]').attributes('href')).toContain(
      'month=2027-03',
    );
  });
});
