import { flushPromises } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { resetSession, setSession } from '../src/session';
import SettingsView from '../src/views/SettingsView.vue';
import { mountWithRouter } from './support/mountWithRouter';

vi.mock('../src/api/settings', async () => {
  const { settingsData } = await import('./support/settings-data');
  return {
    fetchSettings: vi.fn().mockResolvedValue(settingsData()),
    saveTargetTime: vi.fn(),
    saveReminderPreferences: vi.fn(),
    saveReportRecipient: vi.fn(),
    saveAnalysis: vi.fn(),
  };
});

describe('SettingsView', () => {
  afterEach(() => resetSession());

  it('zeigt Titel, Zurück, Ablesezeit und Über Gradmesser', async () => {
    const { wrapper } = await mountWithRouter(SettingsView, '/settings');
    await flushPromises();

    expect(wrapper.get('h1').text()).toBe('Einstellungen');
    expect(wrapper.get('a[href="/"]').text()).toBe('Zurück');
    expect(wrapper.get('a[href="/about"]').text()).toBe('Über Gradmesser');
    expect(wrapper.get('[data-test="target-time"]').text()).toContain('17:00 Uhr');
    expect(wrapper.get('[data-test="report-recipient-card"]').text()).toContain(
      'Monatsliste per Mail',
    );
    expect(wrapper.get('[data-test="analysis-period"]').text()).toContain('1996 bis 2025');
  });

  it('zeigt die Verwaltung nur dem Admin', async () => {
    const recorder = await mountWithRouter(SettingsView, '/settings');
    expect(recorder.wrapper.find('a[href="/admin"]').exists()).toBe(false);

    setSession({ user: { display_name: 'Sohn', role: 'admin' }, device: { id: 1, label: 'PC' } });
    const admin = await mountWithRouter(SettingsView, '/settings');

    expect(admin.wrapper.get('a[href="/admin"]').text()).toBe('Verwaltung');
    expect(admin.wrapper.get('a[href="/admin"] svg').attributes('data-icon')).toBe('admin');
  });

  it('bietet dem Vater ein weiteres Gerät an, dem Admin nicht', async () => {
    setSession({
      user: { display_name: 'Vater', role: 'recorder' },
      device: { id: 2, label: 'Handy' },
    });
    const recorder = await mountWithRouter(SettingsView, '/settings');
    expect(recorder.wrapper.get('a[href="/devices/add"]').text()).toBe('Weiteres Gerät hinzufügen');
    expect(recorder.wrapper.get('a[href="/devices"]').text()).toBe('Meine Geräte');
    const icons = recorder.wrapper.findAll('nav a svg').map((icon) => icon.attributes('data-icon'));
    expect(icons).toEqual(['add-device', 'devices', 'about']);

    setSession({ user: { display_name: 'Sohn', role: 'admin' }, device: { id: 1, label: 'PC' } });
    const admin = await mountWithRouter(SettingsView, '/settings');
    expect(admin.wrapper.find('a[href="/devices/add"]').exists()).toBe(false);
  });
});
