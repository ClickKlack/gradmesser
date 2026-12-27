import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import ChartView from '../src/components/ChartView.vue';

const handlers: Record<string, (event: unknown) => void> = {};
const chart = {
  setOption: vi.fn(),
  resize: vi.fn(),
  dispose: vi.fn(),
  on: vi.fn((name: string, handler: (event: unknown) => void) => {
    handlers[name] = handler;
  }),
};
const init = vi.fn(() => chart);
vi.mock('../src/charts/echarts', () => ({ init: (...args: unknown[]) => init(...(args as [])) }));

const option = { series: [{ color: '#0b4a6f' }] };

describe('ChartView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    init.mockClear();
    chart.setOption.mockReset();
    chart.resize.mockReset();
    chart.dispose.mockReset();
  });

  afterEach(() => vi.unstubAllGlobals());

  it('zeichnet mit SVG und beschriftet das Diagramm', async () => {
    const wrapper = mount(ChartView, { props: { option, label: 'Verlauf' } });
    await flushPromises();

    expect(init).toHaveBeenCalledWith(wrapper.element, undefined, { renderer: 'svg' });
    expect(chart.setOption).toHaveBeenCalledWith(option, true);
    expect(wrapper.attributes('role')).toBe('img');
    expect(wrapper.attributes('aria-label')).toBe('Verlauf');
  });

  it('meldet den angetippten Punkt auf der x-Achse', async () => {
    const wrapper = mount(ChartView, { props: { option, label: 'Verlauf' } });
    await flushPromises();

    handlers.updateAxisPointer?.({
      axesInfo: [
        { axisDim: 'y', value: 3 },
        { axisDim: 'x', value: 2 },
      ],
    });
    handlers.updateAxisPointer?.({ axesInfo: [] });
    handlers.updateAxisPointer?.({});

    expect(wrapper.emitted('point')).toEqual([[2]]);
  });

  it('meldet die gezeigte oder angetippte Zelle', async () => {
    const wrapper = mount(ChartView, { props: { option, label: 'Heatmap' } });
    await flushPromises();

    handlers.mouseover?.({ value: [3, 1, -2.5] });
    handlers.click?.({ value: [4, 0] });
    handlers.click?.({ value: 7 });
    handlers.mouseover?.({ value: [1, 'x'] });
    handlers.mouseover?.({});

    expect(wrapper.emitted('item')).toEqual([[[3, 1, -2.5]], [[4, 0]]]);
  });

  it('zeichnet neu, wenn sich die Optionen ändern, und passt sich der Breite an', async () => {
    vi.stubGlobal('ResizeObserver', undefined);
    const wrapper = mount(ChartView, { props: { option, label: 'Verlauf' } });
    await flushPromises();

    await wrapper.setProps({ option: { series: [] } });
    window.dispatchEvent(new Event('resize'));

    expect(chart.setOption).toHaveBeenLastCalledWith({ series: [] }, true);
    expect(chart.resize).toHaveBeenCalled();
  });

  it('beobachtet den Platz im Layout und räumt auf', async () => {
    let callback: () => void = () => undefined;
    const disconnect = vi.fn();
    vi.stubGlobal(
      'ResizeObserver',
      class {
        constructor(handler: () => void) {
          callback = handler;
        }
        observe() {}
        disconnect = disconnect;
      },
    );
    const wrapper = mount(ChartView, { props: { option, label: 'Verlauf' } });
    await flushPromises();

    callback();
    wrapper.unmount();
    window.dispatchEvent(new Event('resize'));

    expect(chart.resize).toHaveBeenCalledTimes(1);
    expect(disconnect).toHaveBeenCalled();
    expect(chart.dispose).toHaveBeenCalled();
  });

  it('legt kein Diagramm mehr an, wenn die Ansicht vor dem Laden verlassen wurde', async () => {
    const wrapper = mount(ChartView, { props: { option, label: 'Verlauf' } });
    wrapper.unmount();
    await flushPromises();

    expect(init).not.toHaveBeenCalled();
  });
});
