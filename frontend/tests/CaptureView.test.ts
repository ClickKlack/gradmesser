import { describe, expect, it } from 'vitest';
import { mountWithRouter } from './support/mountWithRouter';
import App from '../src/App.vue';

describe('CaptureView', () => {
  it('nennt den Stichtag und führt zurück zur Startseite', async () => {
    const { wrapper } = await mountWithRouter(App, '/capture/2026-12-20');

    expect(wrapper.get('h1').text()).toBe('Werte vom 20. Dezember');
    expect(wrapper.get('a[href="/"]').text()).toBe('Zurück');
  });

  it('führt bei ungültigem Datum zur Startseite', async () => {
    const { router } = await mountWithRouter(App, '/capture/heute');

    expect(router.currentRoute.value.path).toBe('/');
  });
});
