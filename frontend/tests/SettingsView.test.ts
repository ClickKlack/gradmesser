import { describe, expect, it } from 'vitest';
import SettingsView from '../src/views/SettingsView.vue';
import { mountWithRouter } from './support/mountWithRouter';

describe('SettingsView', () => {
  it('zeigt Titel, Zurück und Über Gradmesser', async () => {
    const { wrapper } = await mountWithRouter(SettingsView, '/settings');

    expect(wrapper.get('h1').text()).toBe('Einstellungen');
    expect(wrapper.get('a[href="/"]').text()).toBe('Zurück');
    expect(wrapper.get('a[href="/about"]').text()).toBe('Über Gradmesser');
  });
});
