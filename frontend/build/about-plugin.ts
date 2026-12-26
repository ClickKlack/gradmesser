import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import type { Plugin } from 'vite';
import type { AboutData, LibraryLicense } from '../src/about-data.ts';
import { parseChangelog } from './changelog.ts';
import {
  composerLicenses,
  licenseFromSourceHeader,
  npmLicenses,
  packageNameFromModuleId,
  productionDependencies,
  type PackageInfo,
} from './licenses.ts';

const CHANGELOG_ENTRIES = 5;
const LICENSE_FILE = /^(licen[cs]e|copying)(\.(md|txt))?$/i;

/**
 * Erzeugt about.json für die Über-Seite (SPEC 6.5): Version, die letzten Einträge
 * aus CHANGELOG.md und alle ausgelieferten Bibliotheken mit Lizenztext.
 *
 * Beim Bauen stammen die npm-Pakete aus dem fertigen Bundle, also genau das, was
 * im Browser ankommt. Im Entwicklungsserver gibt es noch kein Bundle; dort gelten
 * alle Laufzeitabhängigkeiten.
 */
export function aboutPlugin(projectRoot: string): Plugin {
  return {
    name: 'gradmesser-about',
    generateBundle(_options, bundle) {
      const modules = Object.values(bundle).flatMap((item) =>
        item.type === 'chunk' ? item.moduleIds : [],
      );
      // Direkte Abhängigkeiten immer mitzählen: Ein Paket wie vue, das nur
      // weiterreicht, erscheint im Bundle sonst nicht als eigenes Modul.
      const names = [
        ...directDependencies(projectRoot),
        ...modules.map(packageNameFromModuleId).filter((name): name is string => name !== null),
      ];
      this.emitFile({
        type: 'asset',
        fileName: 'about.json',
        source: JSON.stringify(aboutData(projectRoot, npmPackages(projectRoot, names))),
      });
    },
    configureServer(server) {
      server.middlewares.use('/about.json', (_request, response) => {
        const names = productionDependencies(
          readJson(join(projectRoot, 'package-lock.json')),
          directDependencies(projectRoot),
        );
        response.setHeader('Content-Type', 'application/json; charset=utf-8');
        response.end(JSON.stringify(aboutData(projectRoot, npmPackages(projectRoot, names))));
      });
    },
  };
}

function aboutData(projectRoot: string, frontend: LibraryLicense[]): AboutData {
  const buildInfoPath = join(projectRoot, 'build-info.json');
  if (!existsSync(buildInfoPath)) {
    throw new Error('build-info.json fehlt. Bitte zuerst bin/build-info ausführen.');
  }
  return {
    build: readJson(buildInfoPath),
    changelog: parseChangelog(
      readFileSync(join(projectRoot, 'CHANGELOG.md'), 'utf8'),
      CHANGELOG_ENTRIES,
    ),
    libraries: {
      backend: composerLicenses(readJson(join(projectRoot, 'composer.lock')), (name) =>
        licenseText(join(projectRoot, 'vendor', name)),
      ),
      frontend,
    },
  };
}

function npmPackages(projectRoot: string, names: string[]): LibraryLicense[] {
  return npmLicenses(names, (name): PackageInfo => {
    const directory = join(projectRoot, 'node_modules', name);
    const manifest = readJson<PackageManifest>(join(directory, 'package.json'));
    return {
      version: manifest.version,
      license: manifest.license,
      text: licenseText(directory) ?? headerLicenseText(projectRoot, directory, manifest),
    };
  });
}

interface PackageManifest {
  version?: string;
  license?: string;
  module?: string;
  main?: string;
}

/** Für Pakete ohne Lizenzdatei, siehe licenseFromSourceHeader. */
function headerLicenseText(
  projectRoot: string,
  directory: string,
  manifest: PackageManifest,
): string | undefined {
  const entry = join(directory, manifest.module ?? manifest.main ?? 'index.js');
  if (!existsSync(entry)) {
    return undefined;
  }
  const textsDirectory = join(projectRoot, 'frontend', 'build', 'license-texts');
  const standardTexts = Object.fromEntries(
    readdirSync(textsDirectory)
      .filter((name) => name.endsWith('.txt'))
      .map((name) => [name.slice(0, -4), readFileSync(join(textsDirectory, name), 'utf8')]),
  );
  return licenseFromSourceHeader(readFileSync(entry, 'utf8'), manifest.license, standardTexts);
}

function directDependencies(projectRoot: string): string[] {
  const manifest = readJson<{ dependencies?: Record<string, string> }>(
    join(projectRoot, 'package.json'),
  );
  return Object.keys(manifest.dependencies ?? {});
}

function licenseText(directory: string): string | undefined {
  if (!existsSync(directory)) {
    return undefined;
  }
  const file = readdirSync(directory).find((name) => LICENSE_FILE.test(name));
  return file === undefined ? undefined : readFileSync(join(directory, file), 'utf8');
}

function readJson<T>(path: string): T {
  return JSON.parse(readFileSync(path, 'utf8')) as T;
}
