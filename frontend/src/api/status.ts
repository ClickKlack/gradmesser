/** Antwort von GET /api/v1/status. */
export interface ServerStatus {
  version: string;
  build_date: string;
  commit: string;
  repository_url: string | null;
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
    (typeof record.repository_url === 'string' || record.repository_url === null)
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
  return data;
}
