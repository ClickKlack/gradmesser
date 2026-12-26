import { ref } from 'vue';
import { api, type ApiClient } from './api/client';
import { fetchSession, type Session } from './api/session';

/**
 * Anmeldestand dieses Geräts. Wird einmal beim Start geladen und nach
 * Kopplung, Anmeldung und Abmeldung gesetzt.
 */
export const currentSession = ref<Session | null>(null);
let loaded = false;

export async function ensureSessionLoaded(client: ApiClient = api): Promise<Session | null> {
  if (!loaded) {
    currentSession.value = await fetchSession(client);
    loaded = true;
  }
  return currentSession.value;
}

export function setSession(session: Session | null): void {
  currentSession.value = session;
  loaded = true;
}

/** Nur für Tests: vergisst den geladenen Stand. */
export function resetSession(): void {
  currentSession.value = null;
  loaded = false;
}
