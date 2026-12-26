/**
 * Zufällige UUID für jeden Speichervorgang (SPEC 5.6). crypto.randomUUID gibt es
 * nur über HTTPS; getRandomValues auch beim Test im WLAN über HTTP.
 */
type Random = (bytes: Uint8Array<ArrayBuffer>) => Uint8Array<ArrayBuffer>;

export function createUuid(random: Random = (bytes) => crypto.getRandomValues(bytes)): string {
  const bytes = random(new Uint8Array(new ArrayBuffer(16)));
  // Version 4 und Variante nach RFC 9562, damit das Backend die Form erkennt.
  bytes[6] = ((bytes[6] ?? 0) & 0x0f) | 0x40;
  bytes[8] = ((bytes[8] ?? 0) & 0x3f) | 0x80;
  const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
