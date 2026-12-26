import type { ChangelogEntry } from '../src/about-data.ts';

const HEADING = /^## (\d+\.\d+\.\d+) – (\d{4}-\d{2}-\d{2})\s*$/;

/**
 * Liest die neuesten Einträge aus CHANGELOG.md. Erwartet je Version eine Zeile
 * „## 1.9.0 – 2027-03-14“ und darunter Stichpunkte mit „- “.
 */
export function parseChangelog(markdown: string, limit: number): ChangelogEntry[] {
  const entries: ChangelogEntry[] = [];
  let current: ChangelogEntry | null = null;
  for (const line of markdown.split(/\r?\n/)) {
    const heading = HEADING.exec(line);
    if (heading !== null) {
      current = { version: heading[1] ?? '', date: heading[2] ?? '', items: [] };
      entries.push(current);
    } else if (line.startsWith('## ')) {
      throw new Error(`CHANGELOG.md: Überschrift ohne Version und Datum: ${line}`);
    } else if (current !== null && line.startsWith('- ')) {
      current.items.push(line.slice(2).trim());
    }
  }
  return entries.slice(0, limit);
}
