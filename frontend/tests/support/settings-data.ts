import type { Settings } from '../../src/api/settings';

/** Antwort von GET /settings mit erfundenen Werten. */
export function settingsData(overrides: Partial<Settings> = {}): Settings {
  return {
    target_time: '17:00',
    reminders: { before_enabled: true, after_enabled: true, lead_minutes: 15, after_time: '19:00' },
    report_recipient: null,
    push: { public_key: 'BPublicKeyExample', subscribed: false },
    ...overrides,
  };
}
