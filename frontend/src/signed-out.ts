import type { Router } from 'vue-router';
import { currentSession, setSession } from './session';

/**
 * Reagiert darauf, dass der Server dieses Gerät nicht mehr kennt, etwa weil der
 * Admin es gesperrt hat. Ohne bekannte Anmeldung ist das der normale Stand beim
 * Start und keine Abmeldung.
 */
export function handleSignedOut(router: Router): void {
  if (currentSession.value === null) {
    return;
  }
  setSession(null);
  void router.replace({ name: 'pair' });
}
