declare const __APP_BUILD__: string | undefined;

/**
 * Version und Commit, mit denen diese Oberfläche gebaut wurde, etwa „0.5.0+953738a“.
 * Vergleichbar mit /status, um eine neuere Version auf dem Server zu erkennen.
 */
export const BUILD_ID: string = typeof __APP_BUILD__ === 'string' ? __APP_BUILD__ : 'dev';

export function buildIdOf(status: { version: string; commit: string }): string {
  return `${status.version}+${status.commit}`;
}
