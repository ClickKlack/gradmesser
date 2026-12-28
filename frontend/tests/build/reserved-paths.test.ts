import { describe, expect, it } from 'vitest';
import { existsSync, readFileSync } from 'node:fs';

// Vitest läuft aus dem Wurzelordner des Projekts (vitest.config.ts).
const root = process.cwd() + '/';

// Apache leitet /icons/ in seiner Standardkonfiguration auf einen eigenen Ordner um.
// Auf Shared Hosting antwortet der Pfad deshalb mit 404, der Service Worker scheitert
// an seiner Vorab-Liste und die App lässt sich nicht installieren.
const FILES_WITH_ICON_PATHS = [
  'frontend/index.html',
  'vite.config.ts',
  'frontend/src/sw/sw.ts',
  'frontend/src/views/AboutView.vue',
];

describe('Pfade, die der Webserver selbst belegt', () => {
  it.each(FILES_WITH_ICON_PATHS)('%s verweist nicht auf /icons/', (file) => {
    const source = readFileSync(root + file, 'utf8');

    expect(source).not.toMatch(/['"/]icons\//);
  });

  it('die Icons liegen in public/app-icons/', () => {
    expect(existsSync(root + 'public/app-icons/icon-192.png')).toBe(true);
    expect(existsSync(root + 'public/icons')).toBe(false);
  });
});
