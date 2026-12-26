import type { RouteLocationRaw, Router } from 'vue-router';

/** Kam die Navigation aus der App selbst, gibt es einen Eintrag davor. */
export function canGoBack(router: Router): boolean {
  return typeof router.options.history.state.back === 'string';
}

/**
 * „Zurück“ dahin, wo man herkam. Ohne Vorgänger, etwa nach einem geöffneten
 * Link, geht es zur übergeordneten Seite.
 */
export async function goBack(router: Router, fallback: RouteLocationRaw): Promise<void> {
  if (canGoBack(router)) {
    router.back();
    return;
  }
  await router.push(fallback);
}
