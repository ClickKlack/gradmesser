import { describe, expect, it } from 'vitest';
import { t } from '../src/i18n';

describe('t', () => {
  it('liefert den deutschen Text', () => {
    expect(t('appSubtitle')).toBe('Temperaturen seit 1979');
  });

  it('setzt Platzhalter ein', () => {
    expect(t('versionLine', { version: '1.9.0', date: '14. März 2027' })).toBe(
      'Version 1.9.0 vom 14. März 2027',
    );
  });

  it('lässt fehlende Platzhalter sichtbar stehen', () => {
    expect(t('versionLine', { version: '1.9.0' })).toBe('Version 1.9.0 vom {date}');
  });
});
