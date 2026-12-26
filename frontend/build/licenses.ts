import type { LibraryLicense } from '../src/about-data.ts';

/** Angaben eines Pakets, wie sie aus dem Paketordner gelesen werden. */
export interface PackageInfo {
  version: string | undefined;
  license: string | undefined;
  text: string | undefined;
}

interface ComposerLock {
  packages: { name: string; version: string; license?: string[] }[];
}

interface PackageLock {
  packages: Record<string, { dependencies?: Record<string, string> }>;
}

/**
 * Paketname aus einem Modulpfad wie „/x/node_modules/@vue/shared/dist/a.js“.
 * Bei verschachtelten node_modules zählt das innerste Paket.
 */
export function packageNameFromModuleId(id: string): string | null {
  const marker = '/node_modules/';
  const index = id.replace(/\\/g, '/').lastIndexOf(marker);
  if (index === -1) {
    return null;
  }
  const parts = id
    .replace(/\\/g, '/')
    .slice(index + marker.length)
    .split('/');
  const first = parts[0] ?? '';
  if (first.startsWith('@')) {
    return parts[1] === undefined ? null : `${first}/${parts[1]}`;
  }
  return first === '' ? null : first;
}

/**
 * Lizenzen der ausgelieferten PHP-Pakete. Pakete aus require-dev stehen in
 * composer.lock unter packages-dev und werden nicht ausgeliefert.
 */
export function composerLicenses(
  lock: ComposerLock,
  readText: (name: string) => string | undefined,
): LibraryLicense[] {
  return lock.packages.map((entry) =>
    complete(entry.name, {
      version: entry.version.replace(/^v/, ''),
      license: entry.license?.join(' OR '),
      text: readText(entry.name),
    }),
  );
}

export function npmLicenses(
  names: Iterable<string>,
  readPackage: (name: string) => PackageInfo,
): LibraryLicense[] {
  return [...new Set(names)].sort().map((name) => complete(name, readPackage(name)));
}

/**
 * Alle Pakete, die von den Laufzeitabhängigkeiten aus erreichbar sind. Nur für
 * den Entwicklungsserver, wo es noch kein Bundle gibt; die Liste ist dort länger.
 */
export function productionDependencies(lock: PackageLock, direct: string[]): string[] {
  const seen = new Set<string>();
  const queue = [...direct];
  while (queue.length > 0) {
    const name = queue.shift() ?? '';
    if (seen.has(name)) {
      continue;
    }
    seen.add(name);
    queue.push(...Object.keys(lock.packages[`node_modules/${name}`]?.dependencies ?? {}));
  }
  return [...seen].sort();
}

/**
 * Bricht ab, wenn eine Angabe fehlt (SPEC 6.5): Eine Bibliothek ohne Lizenz darf
 * nicht unbemerkt ausgeliefert werden.
 */
function complete(name: string, info: PackageInfo): LibraryLicense {
  const missing = [
    info.version ? null : 'Version',
    info.license ? null : 'Lizenz',
    info.text?.trim() ? null : 'Lizenztext',
  ].filter((item): item is string => item !== null);
  if (missing.length > 0) {
    throw new Error(`Bibliothek ${name}: ${missing.join(', ')} fehlt.`);
  }
  return {
    name,
    version: info.version ?? '',
    license: info.license ?? '',
    text: (info.text ?? '').trim(),
  };
}
