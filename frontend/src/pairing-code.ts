/** Nur Ziffern, höchstens acht. Leerzeichen und andere Zeichen fallen weg. */
export function normalizePairingCode(input: string): string {
  return input.replace(/\D/g, '').slice(0, PAIRING_CODE_LENGTH);
}

export const PAIRING_CODE_LENGTH = 8;

/** Darstellung in zwei Vierergruppen (SPEC 11), getrennt mit Bindestrich: „4827-1536“. */
export function formatPairingCode(code: string): string {
  return code.length > 4 ? `${code.slice(0, 4)}-${code.slice(4)}` : code;
}

/** Je Stelle eine Ziffer oder leer, damit die Oberfläche alle acht Kästchen zeigt. */
export function pairingCodeSlots(code: string): string[] {
  return Array.from({ length: PAIRING_CODE_LENGTH }, (_, index) => code[index] ?? '');
}

/**
 * Code aus der Zwischenablage: acht Ziffern, auch als „4827-1536“ oder mit
 * Leerzeichen. Anderer Text liefert null und wird nicht übernommen.
 */
export function pairingCodeFromClipboard(text: string): string | null {
  const match = /^\s*(\d{4})[\s-]?(\d{4})\s*$/.exec(text);
  return match ? `${match[1]}${match[2]}` : null;
}

/**
 * Code aus dem URL-Fragment, etwa „#code=48271536“ aus dem QR-Code. Er steht
 * im Fragment, damit er in keinem Server-Log landet.
 */
export function pairingCodeFromHash(hash: string): string {
  const match = /^#code=(\d{8})$/.exec(hash);
  return match?.[1] ?? '';
}
