import type { Settings } from '../../src/api/settings';

/** Antwort von GET /settings mit erfundenen Werten. */
export function settingsData(overrides: Partial<Settings> = {}): Settings {
  return {
    target_time: '17:00',
    reminders: { before_enabled: true, after_enabled: true, lead_minutes: 15, after_time: '19:00' },
    report_recipient: null,
    analysis: {
      reference_period: { start_year: 1996, end_year: 2025 },
      year_threshold: 58,
      last_year: 2026,
    },
    push: { public_key: 'BPublicKeyExample', subscribed: false },
    ...overrides,
  };
}
