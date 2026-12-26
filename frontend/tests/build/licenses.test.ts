import { describe, expect, it } from 'vitest';
import {
  composerLicenses,
  npmLicenses,
  packageNameFromModuleId,
  productionDependencies,
  type PackageInfo,
} from '../../build/licenses';

describe('packageNameFromModuleId', () => {
  it.each([
    ['/app/node_modules/plain-lib/dist/index.js', 'plain-lib'],
    ['/app/node_modules/@scope/lib/index.js', '@scope/lib'],
    ['/app/node_modules/outer/node_modules/inner/a.js', 'inner'],
    ['C:\\app\\node_modules\\win-lib\\a.js', 'win-lib'],
    ['\u0000/app/node_modules/virtual-lib/a.js?commonjs', 'virtual-lib'],
  ])('%s gehört zu %s', (id, name) => {
    expect(packageNameFromModuleId(id)).toBe(name);
  });

  it.each([
    '/app/frontend/src/main.ts',
    '/app/node_modules/',
    '/app/node_modules/@scope',
    'plugin-vue:export-helper',
  ])('%s gehört zu keinem Paket', (id) => {
    expect(packageNameFromModuleId(id)).toBeNull();
  });
});

describe('composerLicenses', () => {
  const texts: Record<string, string> = { 'vendor/a': '  Text A\n', 'vendor/b': 'Text B' };

  it('liest Version, Lizenz und Text der ausgelieferten Pakete', () => {
    const lock = {
      packages: [
        { name: 'vendor/a', version: 'v1.2.3', license: ['MIT'] },
        { name: 'vendor/b', version: '4.0.0', license: ['GPL-2.0-only', 'MIT'] },
      ],
    };

    expect(composerLicenses(lock, (name) => texts[name])).toEqual([
      { name: 'vendor/a', version: '1.2.3', license: 'MIT', text: 'Text A' },
      { name: 'vendor/b', version: '4.0.0', license: 'GPL-2.0-only OR MIT', text: 'Text B' },
    ]);
  });

  it('bricht ab, wenn die Lizenz fehlt', () => {
    const lock = { packages: [{ name: 'vendor/a', version: '1.0.0' }] };

    expect(() => composerLicenses(lock, (name) => texts[name])).toThrow(
      'Bibliothek vendor/a: Lizenz fehlt.',
    );
  });

  it('bricht ab, wenn die Lizenzliste leer ist', () => {
    const lock = { packages: [{ name: 'vendor/a', version: '1.0.0', license: [] }] };

    expect(() => composerLicenses(lock, (name) => texts[name])).toThrow('Lizenz fehlt');
  });
});

describe('npmLicenses', () => {
  const packages: Record<string, PackageInfo> = {
    'b-lib': { version: '2.0.0', license: 'ISC', text: 'B' },
    'a-lib': { version: '1.0.0', license: 'MIT', text: 'A' },
  };
  const read = (name: string): PackageInfo =>
    packages[name] ?? { version: undefined, license: undefined, text: undefined };

  it('sortiert und entfernt doppelte Namen', () => {
    expect(npmLicenses(['b-lib', 'a-lib', 'b-lib'], read).map((entry) => entry.name)).toEqual([
      'a-lib',
      'b-lib',
    ]);
  });

  it('nennt alle fehlenden Angaben', () => {
    expect(() => npmLicenses(['missing'], read)).toThrow(
      'Bibliothek missing: Version, Lizenz, Lizenztext fehlt.',
    );
  });

  it('bricht bei leerem Lizenztext ab', () => {
    const blank = (): PackageInfo => ({ version: '1.0.0', license: 'MIT', text: ' \n ' });

    expect(() => npmLicenses(['blank'], blank)).toThrow('Bibliothek blank: Lizenztext fehlt.');
  });

  it('liefert für keine Pakete eine leere Liste', () => {
    expect(npmLicenses([], read)).toEqual([]);
  });
});

describe('productionDependencies', () => {
  it('folgt den Abhängigkeiten, auch im Kreis', () => {
    const lock = {
      packages: {
        '': { dependencies: { app: '1' } },
        'node_modules/top': { dependencies: { middle: '^1', shared: '^1' } },
        'node_modules/middle': { dependencies: { shared: '^1', top: '^1' } },
        'node_modules/shared': {},
        'node_modules/dev-only': {},
      },
    };

    expect(productionDependencies(lock, ['top'])).toEqual(['middle', 'shared', 'top']);
  });

  it('nimmt unbekannte Pakete ohne Abhängigkeiten auf', () => {
    expect(productionDependencies({ packages: {} }, ['lonely'])).toEqual(['lonely']);
  });
});
