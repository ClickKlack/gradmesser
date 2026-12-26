import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { routes } from '../src/router';
import AnalysisView from '../src/views/AnalysisView.vue';

describe('AnalysisView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
  });

  afterEach(() => vi.useRealTimers());

  async function render() {
    const router = createRouter({ history: createMemoryHistory(), routes });
    await router.push('/analysis');
    const wrapper = mount(AnalysisView, { global: { plugins: [router] } });
    await flushPromises();
    return wrapper;
  }

  it('führt zu Monat, Jahr und Zahlentabellen', async () => {
    vi.setSystemTime(new Date('2026-12-26T09:00:00Z'));
    const wrapper = await render();

    expect(wrapper.get('h1').text()).toBe('Auswertung');
    expect(wrapper.get('[data-test="this-month"]').attributes('href')).toBe('/month/2026-12');
    expect(wrapper.get('[data-test="this-year"]').attributes('href')).toBe('/year/2026');
    expect(wrapper.get('[data-test="tables"]').attributes('href')).toBe('/tables');
  });

  it('nimmt beim Jahreswechsel den Tag in Berlin', async () => {
    vi.setSystemTime(new Date('2026-12-31T23:30:00Z'));
    const wrapper = await render();

    expect(wrapper.get('[data-test="this-month"]').attributes('href')).toBe('/month/2027-01');
    expect(wrapper.get('[data-test="this-year"]').attributes('href')).toBe('/year/2027');
  });
});
