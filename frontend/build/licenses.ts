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
 * Lizenztext für Pakete ohne Lizenzdatei: Copyright aus dem Kopfkommentar des
 * Quelltexts, dazu der Standardtext der genannten Lizenz. So steht der Name des
 * Rechteinhabers nur im installierten Paket, nicht im Repository.
 *
 * Liefert undefined, wenn kein Copyright im Kopf steht oder der Standardtext
 * fehlt; dann bricht der Build wie bei jeder fehlenden Angabe ab.
 */
export function licenseFromSourceHeader(
  source: string,
  license: string | undefined,
  standardTexts: Record<string, string>,
): string | undefined {
  const standard = license === undefined ? undefined : standardTexts[license];
  if (standard === undefined) {
    return undefined;
  }
  const header: string[] = [];
  for (const line of source.split(/\r?\n/)) {
    if (!line.startsWith('//')) {
      break;
    }
    const text = line.replace(/^\/\/\s?/, '');
    if (!/^-+$/.test(text.trim())) {
      header.push(text.trimEnd());
    }
  }
  const notice = header.join('\n').trim();
  return /copyright/i.test(notice) ? `${notice}\n\n${standard.trim()}` : undefined;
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
