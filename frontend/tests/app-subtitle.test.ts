import { beforeEach, describe, expect, it } from 'vitest';
import type { Session } from '../src/api/session';
import { appSubtitle, rememberSubtitle } from '../src/app-subtitle';

const base: Session = {
  user: { display_name: 'Vater', role: 'recorder' },
  device: { id: 1, label: 'Handy' },
};

describe('Untertitel im App-Kopf', () => {
  beforeEach(() => localStorage.clear());

  it('nimmt den Untertitel der Sitzung und merkt ihn sich', () => {
    const session = { ...base, app: { subtitle: 'Ein Archiv' } };

    rememberSubtitle(session);

    expect(appSubtitle(session)).toBe('Ein Archiv');
    expect(appSubtitle(null)).toBe('Ein Archiv');
  });

  it('zeigt offline den gemerkten Untertitel', () => {
    localStorage.setItem('gradmesser.subtitle', 'Gemerkt');

    expect(appSubtitle(null)).toBe('Gemerkt');
  });

  it('fällt ohne Angabe auf den Standard zurück und vergisst Altes', () => {
    localStorage.setItem('gradmesser.subtitle', 'Alt');
    const session = { ...base, app: { subtitle: null } };

    rememberSubtitle(session);

    expect(appSubtitle(session)).toBe('Temperaturen seit 1979');
    expect(appSubtitle(null)).toBe('Temperaturen seit 1979');
  });

  it('lässt den gemerkten Wert ohne Sitzung oder ohne Angabe des Servers stehen', () => {
    localStorage.setItem('gradmesser.subtitle', 'Gemerkt');

    rememberSubtitle(null);
    rememberSubtitle(base);

    expect(appSubtitle(base)).toBe('Gemerkt');
  });
});
