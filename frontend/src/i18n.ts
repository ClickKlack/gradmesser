import { de, type TextKey } from './locales/de';

/**
 * Liefert einen Text der Oberfläche und setzt Platzhalter wie {version} ein.
 * Ein fehlender Platzhalterwert bleibt sichtbar stehen, damit der Fehler auffällt.
 */
export function t(key: TextKey, values: Record<string, string> = {}): string {
  return de[key].replace(/\{(\w+)\}/g, (placeholder, name: string) => values[name] ?? placeholder);
}
