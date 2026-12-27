import { flushPromises } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fetchAbout } from '../src/api/about';
import { fetchStatus } from '../src/api/status';
import AboutView from '../src/views/AboutView.vue';
import { aboutFixture } from './support/aboutFixture';
import { mountWithRouter } from './support/mountWithRouter';

vi.mock('../src/api/about', () => ({ fetchAbout: vi.fn() }));
vi.mock('../src/api/status', () => ({ fetchStatus: vi.fn() }));

const status = {
  version: '1.9.0',
  build_date: '2027-03-14',
  commit: 'abc1234',
  repository_url: 'https://example.org/gradmesser/',
  updating: false,
};

async function render() {
  const { wrapper } = await mountWithRouter(AboutView, '/about');
  await flushPromises();
  return wrapper;
}

describe('AboutView', () => {
  beforeEach(() => {
    vi.mocked(fetchAbout).mockReset().mockResolvedValue(aboutFixture);
    vi.mocked(fetchStatus).mockReset().mockResolvedValue(status);
  });

  it('zeigt die Abschnitte in der Reihenfolge der SPEC', async () => {
    const text = (await render()).text();
    const order = [
      'Version 1.9.0 vom 14. März 2027',
      'abc1234',
      'Was ist das?',
      'Made with ❤️ für Wolfgang.',
      'Was ist neu?',
      'Quellen',
      'Quellcode',
    ].map((part) => text.indexOf(part));

    expect(order.every((position) => position >= 0)).toBe(true);
    expect([...order].sort((a, b) => a - b)).toEqual(order);
  });

  it('zeigt Neuigkeiten mit Version und Datum', async () => {
    const text = (await render()).text();

    expect(text).toContain('Version 1.8.0 vom 1. Februar 2027');
    expect(text).toContain('Erinnerung verbessert');
  });

  it('listet Bibliotheken mit Version, Lizenz und Lizenztext', async () => {
    const wrapper = await render();
    const libraries = wrapper.findAll('details');

    expect(libraries).toHaveLength(2);
    expect(libraries[0]?.text()).toContain('vendor/server-lib 2.1.0, MIT');
    expect(libraries[0]?.get('pre').text()).toBe('MIT Text');
    expect(libraries[1]?.text()).toContain('browser-lib 3.0.1, ISC');
  });

  it('verweist auf den Quellcode der laufenden Version', async () => {
    const link = (await render()).get('a[href*="/tree/"]');

    expect(link.attributes('href')).toBe('https://example.org/gradmesser/tree/v1.9.0');
  });

  it('öffnet externe Verweise in einem neuen Fenster', async () => {
    const external = (await render()).findAll('a[href^="https://"]');

    expect(external).toHaveLength(3);
    for (const link of external) {
      expect(link.attributes('target')).toBe('_blank');
      expect(link.attributes('rel')).toBe('noopener');
    }
  });

  it('führt zurück zu den Einstellungen', async () => {
    expect((await render()).get('a[href="/settings"]').text()).toBe('Zurück');
  });

  it('lässt den Quellcode weg, wenn kein Repository eingetragen ist', async () => {
    vi.mocked(fetchStatus).mockResolvedValue({ ...status, repository_url: null });

    const wrapper = await render();

    expect(wrapper.find('a[href*="/tree/"]').exists()).toBe(false);
    expect(wrapper.text()).not.toContain('Quellcode');
  });

  it('bleibt ohne Server lesbar, nur ohne Quellcode', async () => {
    vi.mocked(fetchStatus).mockRejectedValue(new Error('offline'));

    const wrapper = await render();

    expect(wrapper.text()).toContain('Made with ❤️ für Wolfgang.');
    expect(wrapper.text()).not.toContain('Quellcode');
  });

  it('meldet, wenn die Angaben fehlen', async () => {
    vi.mocked(fetchAbout).mockRejectedValue(new Error('404'));

    const wrapper = await render();

    expect(wrapper.get('[role="alert"]').text()).toContain('nicht laden');
    expect(fetchStatus).not.toHaveBeenCalled();
  });

  it('zeigt während des Ladens einen Hinweis', async () => {
    vi.mocked(fetchAbout).mockReturnValue(new Promise(() => undefined));

    const { wrapper } = await mountWithRouter(AboutView, '/about');

    expect(wrapper.text()).toContain('Wird geladen');
  });
});
