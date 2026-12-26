import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import HomeView from '../src/views/HomeView.vue';
import { fetchStatus } from '../src/api/status';

vi.mock('../src/api/status', () => ({ fetchStatus: vi.fn() }));

describe('HomeView', () => {
  beforeEach(() => {
    vi.mocked(fetchStatus).mockReset();
  });

  it('zeigt Name, Untertitel und Version', async () => {
    vi.mocked(fetchStatus).mockResolvedValue({
      version: '0.1.0',
      build_date: '2026-12-26',
      commit: 'abc1234',
    });

    const wrapper = mount(HomeView);
    await flushPromises();

    expect(wrapper.text()).toContain('Gradmesser');
    expect(wrapper.text()).toContain('Temperaturen seit 1979');
    expect(wrapper.text()).toContain('Version 0.1.0 vom 26. Dezember 2026');
    expect(wrapper.text()).toContain('abc1234');
    expect(wrapper.find('[role="alert"]').exists()).toBe(false);
  });

  it('meldet einen nicht erreichbaren Server dauerhaft', async () => {
    vi.mocked(fetchStatus).mockRejectedValue(new Error('offline'));

    const wrapper = mount(HomeView);
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain('nicht erreichbar');
    expect(wrapper.text()).not.toContain('Version');
  });
});
