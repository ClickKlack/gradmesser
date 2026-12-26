import { describe, expect, it } from 'vitest';
import { parseChangelog } from '../../build/changelog';

const changelog = [
  '# Änderungen',
  '',
  'Einleitung, die nicht zählt.',
  '',
  '## 1.2.0 – 2027-03-14',
  '',
  '- Erster Punkt',
  '- Zweiter Punkt  ',
  '',
  '## 1.1.0 – 2027-02-01',
  '- Älterer Punkt',
  '',
  '## 1.0.0 – 2027-01-01',
  '- Start',
].join('\n');

describe('parseChangelog', () => {
  it('liest Version, Datum und Stichpunkte', () => {
    expect(parseChangelog(changelog, 5)).toEqual([
      { version: '1.2.0', date: '2027-03-14', items: ['Erster Punkt', 'Zweiter Punkt'] },
      { version: '1.1.0', date: '2027-02-01', items: ['Älterer Punkt'] },
      { version: '1.0.0', date: '2027-01-01', items: ['Start'] },
    ]);
  });

  it('begrenzt auf die neuesten Einträge', () => {
    expect(parseChangelog(changelog, 2).map((entry) => entry.version)).toEqual(['1.2.0', '1.1.0']);
  });

  it('versteht Windows-Zeilenenden', () => {
    expect(parseChangelog(changelog.replace(/\n/g, '\r\n'), 1)[0]?.items).toHaveLength(2);
  });

  it('liefert für eine leere Datei nichts', () => {
    expect(parseChangelog('', 5)).toEqual([]);
  });

  it('bricht bei einer Überschrift ohne Version ab', () => {
    expect(() => parseChangelog('## Unveröffentlicht\n- Punkt', 5)).toThrow('Unveröffentlicht');
  });
});
