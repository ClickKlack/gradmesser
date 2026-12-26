import type { AboutData } from '../../src/about-data';

/** Erfundene Angaben, wie sie about.json beim Bauen enthält. */
export const aboutFixture: AboutData = {
  build: { version: '1.9.0', build_date: '2027-03-14', commit: 'abc1234' },
  changelog: [
    { version: '1.9.0', date: '2027-03-14', items: ['Zahlentabelle ergänzt'] },
    { version: '1.8.0', date: '2027-02-01', items: ['Erinnerung verbessert', 'Text korrigiert'] },
  ],
  libraries: {
    backend: [{ name: 'vendor/server-lib', version: '2.1.0', license: 'MIT', text: 'MIT Text' }],
    frontend: [{ name: 'browser-lib', version: '3.0.1', license: 'ISC', text: 'ISC Text' }],
  },
};
