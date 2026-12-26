import type { PairingStatus } from './api/devices';

/** Wie oft das erzeugende Gerät nachfragt, ob der Code eingelöst wurde. */
export const PAIRING_POLL_MS = 3000;

export type PairingOutcome = { kind: 'used'; label: string } | { kind: 'gone' } | null;

/**
 * Deutet den Stand des neuesten Codes aus Sicht des Geräts, das den Code mit
 * der Nummer codeId zeigt. Ein neuerer Code von anderswo macht den eigenen ungültig.
 */
export function pairingOutcome(status: PairingStatus, codeId: number): PairingOutcome {
  if (status.id !== codeId) {
    return { kind: 'gone' };
  }
  if (status.state === 'used') {
    return { kind: 'used', label: status.device_label ?? '' };
  }
  return status.state === 'pending' ? null : { kind: 'gone' };
}

/**
 * Fragt regelmäßig nach, bis ein Ergebnis da ist. Netzfehler werden still
 * übergangen; die nächste Abfrage versucht es wieder.
 */
export function watchPairing(
  fetchStatus: () => Promise<PairingStatus>,
  codeId: number,
  onOutcome: (outcome: NonNullable<PairingOutcome>) => void,
): () => void {
  let stopped = false;
  const timer = setInterval(async () => {
    try {
      const outcome = pairingOutcome(await fetchStatus(), codeId);
      if (outcome !== null && !stopped) {
        stop();
        onOutcome(outcome);
      }
    } catch {
      // Nächster Versuch beim nächsten Takt.
    }
  }, PAIRING_POLL_MS);
  function stop(): void {
    stopped = true;
    clearInterval(timer);
  }
  return stop;
}
