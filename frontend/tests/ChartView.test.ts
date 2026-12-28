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
  getDataURL: vi.fn(() => 'data:image/svg+xml;charset=UTF-8,<svg/>'),
  getWidth: vi.fn(() => 640),
  getHeight: vi.fn(() => 288),
};
const init = vi.fn(() => chart);
vi.mock('../src/charts/echarts', () => ({ init: (...args: unknown[]) => init(...(args as [])) }));
const chartPng = vi.fn();
vi.mock('../src/export/chart-image', () => ({
  chartPng: (...args: unknown[]) => chartPng(...args),
}));
const deliverFile = vi.fn();
vi.mock('../src/export/file-delivery', () => ({
  deliverFile: (...args: unknown[]) => deliverFile(...args),
}));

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

    const element = wrapper.get('.chart');
    expect(init).toHaveBeenCalledWith(element.element, undefined, { renderer: 'svg' });
    expect(chart.setOption).toHaveBeenCalledWith(option, true);
    expect(element.attributes('role')).toBe('img');
    expect(element.attributes('aria-label')).toBe('Verlauf');
    expect(wrapper.find('[data-test="chart-image"]').exists()).toBe(false);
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

  it('gibt Klasse und Stil der Umgebung an das Diagramm weiter', async () => {
    const wrapper = mount(ChartView, {
      props: { option, label: 'Verlauf', downloadable: true },
      attrs: { class: 'year-chart', style: '--chart-height: 20rem' },
    });
    await flushPromises();

    const element = wrapper.get('.chart');
    expect(element.classes()).toContain('year-chart');
    expect(element.attributes('style')).toContain('--chart-height: 20rem');
    expect(wrapper.get('.chart-image').attributes('class')).toBe('chart-image');
  });

  it('gibt dem Bild die Quelle mit', async () => {
    chartPng.mockResolvedValueOnce(new Blob(['png']));
    deliverFile.mockResolvedValueOnce(undefined);
    const wrapper = mount(ChartView, {
      props: { option, label: 'Monat', downloadable: true, source: 'Quelle: DWD' },
    });
    await flushPromises();

    await wrapper.get('[data-test="chart-image"]').trigger('click');
    await flushPromises();

    expect(chartPng.mock.lastCall?.[3]).toBe('Quelle: DWD');
  });

  it('speichert das Diagramm als Bild mit Titel', async () => {
    const blob = new Blob(['png'], { type: 'image/png' });
    chartPng.mockResolvedValueOnce(blob);
    deliverFile.mockResolvedValueOnce(undefined);
    const wrapper = mount(ChartView, {
      props: { option, label: 'Jahresverlauf NT 2026', downloadable: true },
    });
    await flushPromises();

    await wrapper.get('[data-test="chart-image"]').trigger('click');
    await flushPromises();

    expect(wrapper.get('[data-test="chart-image"]').text()).toBe('Als Bild');
    expect(chart.getDataURL).toHaveBeenCalledWith({ type: 'svg', backgroundColor: '#ffffff' });
    expect(chartPng).toHaveBeenCalledWith(
      'data:image/svg+xml;charset=UTF-8,<svg/>',
      { width: 640, height: 288 },
      'Jahresverlauf NT 2026',
      null,
    );
    expect(deliverFile).toHaveBeenCalledWith({ blob, fileName: 'Jahresverlauf_NT_2026.png' });
    expect(wrapper.find('[data-test="chart-image-failed"]').exists()).toBe(false);
  });

  it('meldet, wenn das Bild nicht entsteht', async () => {
    chartPng.mockRejectedValueOnce(new Error('kein Canvas'));
    const wrapper = mount(ChartView, { props: { option, label: 'Verlauf', downloadable: true } });
    await flushPromises();

    await wrapper.get('[data-test="chart-image"]').trigger('click');
    await flushPromises();

    expect(wrapper.get('[data-test="chart-image-failed"]').text()).toBe(
      'Der Export ging gerade nicht. Bitte später noch einmal versuchen.',
    );
  });

  it('passt die Breite für den Druck an und gibt sie danach wieder frei', async () => {
    const wrapper = mount(ChartView, { props: { option, label: 'Verlauf' } });
    await flushPromises();

    window.dispatchEvent(new Event('beforeprint'));
    expect(chart.resize).toHaveBeenLastCalledWith({ width: 1000 });
    // Ohne „auto“ behielte ECharts die Druckbreite auch am Schirm. Chrome meldet das
    // Ende des Drucks, solange noch das Drucklayout gilt; darum im nächsten Bild noch einmal.
    const frames: FrameRequestCallback[] = [];
    vi.stubGlobal('requestAnimationFrame', (callback: FrameRequestCallback) =>
      frames.push(callback),
    );
    window.dispatchEvent(new Event('afterprint'));
    expect(chart.resize).toHaveBeenLastCalledWith({ width: 'auto' });
    chart.resize.mockClear();
    frames[0]?.(0);
    expect(chart.resize).toHaveBeenCalledWith();

    wrapper.unmount();
    chart.resize.mockClear();
    window.dispatchEvent(new Event('beforeprint'));
    expect(chart.resize).not.toHaveBeenCalled();
  });
});
