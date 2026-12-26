import { ref } from 'vue';
import { api, type ApiClient } from './api/client';
import { fetchSession, type Session } from './api/session';
import { rememberSubtitle } from './app-subtitle';

/**
 * Anmeldestand dieses Geräts. Wird einmal beim Start geladen und nach
 * Kopplung, Anmeldung und Abmeldung gesetzt.
 */
export const currentSession = ref<Session | null>(null);
let loaded = false;

export async function ensureSessionLoaded(client: ApiClient = api): Promise<Session | null> {
  if (!loaded) {
    currentSession.value = await fetchSession(client);
    rememberSubtitle(currentSession.value);
    loaded = true;
  }
  return currentSession.value;
}

export function setSession(session: Session | null): void {
  currentSession.value = session;
  rememberSubtitle(session);
  loaded = true;
}

/** Nur für Tests: vergisst den geladenen Stand. */
export function resetSession(): void {
  currentSession.value = null;
  loaded = false;
}
