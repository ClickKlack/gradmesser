/** Antwort von GET /api/v1/status. */
export interface ServerStatus {
  version: string;
  build_date: string;
  commit: string;
  repository_url: string | null;
  /** Ein Deployment läuft gerade (SPEC 13.7). */
  updating: boolean;
}

function isServerStatus(value: unknown): value is ServerStatus {
  if (typeof value !== 'object' || value === null) {
    return false;
  }
  const record = value as Record<string, unknown>;
  return (
    typeof record.version === 'string' &&
    typeof record.build_date === 'string' &&
    typeof record.commit === 'string' &&
    (typeof record.repository_url === 'string' || record.repository_url === null) &&
    // Ältere Server kennen das Feld nicht; nach einem Rollback muss die Update-Prüfung weiterlaufen.
    (typeof record.updating === 'boolean' || record.updating === undefined)
  );
}

/**
 * Fragt den Stand des Servers ab. fetch wird übergeben, damit Tests ohne Netz laufen.
 */
export async function fetchStatus(fetchFn: typeof fetch = fetch): Promise<ServerStatus> {
  const response = await fetchFn('/api/v1/status', { headers: { Accept: 'application/json' } });
  if (!response.ok) {
    throw new Error(`Status antwortet mit ${response.status}`);
  }
  const data: unknown = await response.json();
  if (!isServerStatus(data)) {
    throw new Error('Status hat ein unerwartetes Format');
  }
  return { ...data, updating: data.updating === true };
}
