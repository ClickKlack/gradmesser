import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { YearsChartInput } from '../src/charts/years-chart';
import YearsChart from '../src/components/YearsChart.vue';

const chart = { setOption: vi.fn(), resize: vi.fn(), dispose: vi.fn() };
const init = vi.fn(() => chart);
vi.mock('../src/charts/echarts', () => ({ init: (...args: unknown[]) => init(...(args as [])) }));

const input: YearsChartInput = {
  years: [
    { year: 2026, reading_date: '2026-12-20', current_tenths: 5, min_tenths: 1, max_tenths: 9 },
  ],
  field: 'current',
  year: 2026,
  meanTenths: null,
  meanLabel: 'Mittel',
  seriesName: 'Abgelesen',
};

describe('YearsChart', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    init.mockClear();
    chart.setOption.mockReset();
    chart.resize.mockReset();
    chart.dispose.mockReset();
  });

  it('zeichnet mit SVG und beschriftet das Diagramm', async () => {
    const wrapper = mount(YearsChart, { props: { input, label: 'Verlauf' } });
    await flushPromises();

    expect(init).toHaveBeenCalledWith(wrapper.element, undefined, { renderer: 'svg' });
    expect(chart.setOption).toHaveBeenCalledTimes(1);
    expect(wrapper.attributes('role')).toBe('img');
    expect(wrapper.attributes('aria-label')).toBe('Verlauf');
  });

  it('zeichnet neu, wenn die Messgröße wechselt, und passt sich der Breite an', async () => {
    const wrapper = mount(YearsChart, { props: { input, label: 'Verlauf' } });
    await flushPromises();

    await wrapper.setProps({ input: { ...input, field: 'max' } });
    window.dispatchEvent(new Event('resize'));

    expect(chart.setOption).toHaveBeenCalledTimes(2);
    expect(chart.setOption.mock.lastCall?.[0].series[0].color).toBe('#8a3600');
    expect(chart.resize).toHaveBeenCalled();
  });

  it('gibt das Diagramm beim Verlassen frei', async () => {
    const wrapper = mount(YearsChart, { props: { input, label: 'Verlauf' } });
    await flushPromises();

    wrapper.unmount();
    window.dispatchEvent(new Event('resize'));

    expect(chart.dispose).toHaveBeenCalled();
    expect(chart.resize).not.toHaveBeenCalled();
  });

  it('legt kein Diagramm mehr an, wenn die Ansicht vor dem Laden verlassen wurde', async () => {
    const wrapper = mount(YearsChart, { props: { input, label: 'Verlauf' } });
    wrapper.unmount();
    await flushPromises();

    expect(init).not.toHaveBeenCalled();
  });
});

describe('YearsChart mit ResizeObserver', () => {
  it('passt sich an, wenn sich der Platz im Layout ändert', async () => {
    const observed: Element[] = [];
    let callback: () => void = () => undefined;
    const disconnect = vi.fn();
    vi.stubGlobal(
      'ResizeObserver',
      class {
        constructor(handler: () => void) {
          callback = handler;
        }
        observe(element: Element) {
          observed.push(element);
        }
        disconnect = disconnect;
      },
    );
    chart.resize.mockReset();
    const wrapper = mount(YearsChart, { props: { input, label: 'Verlauf' } });
    await flushPromises();

    callback();
    wrapper.unmount();

    expect(observed).toEqual([wrapper.element]);
    expect(chart.resize).toHaveBeenCalledTimes(1);
    expect(disconnect).toHaveBeenCalled();
    vi.unstubAllGlobals();
  });
});
