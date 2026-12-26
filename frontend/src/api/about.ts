import type { AboutData } from '../about-data';

function isAboutData(value: unknown): value is AboutData {
  if (typeof value !== 'object' || value === null) {
    return false;
  }
  const data = value as Record<string, unknown>;
  const libraries = data.libraries as Record<string, unknown> | undefined;
  return (
    typeof data.build === 'object' &&
    data.build !== null &&
    Array.isArray(data.changelog) &&
    Array.isArray(libraries?.backend) &&
    Array.isArray(libraries?.frontend)
  );
}

/**
 * Lädt about.json, die beim Bauen entsteht. fetch wird übergeben, damit Tests ohne Netz laufen.
 */
export async function fetchAbout(fetchFn: typeof fetch = fetch): Promise<AboutData> {
  const response = await fetchFn('/about.json', { headers: { Accept: 'application/json' } });
  if (!response.ok) {
    throw new Error(`about.json antwortet mit ${response.status}`);
  }
  const data: unknown = await response.json();
  if (!isAboutData(data)) {
    throw new Error('about.json hat ein unerwartetes Format');
  }
  return data;
}
