import { buildIdOf } from '../build-id';

/**
 * Neue Versionen kommen sicher an (SPEC 6.5).
 *
 * Der Service Worker liefert die App aus dem Speicher des Geräts, damit sie ohne
 * Netz startet. Damit dabei keine alte Version hängen bleibt:
 * - Beim Start und bei jeder Rückkehr in den Vordergrund fragt die App nach einem
 *   neuen Service Worker. Der Browser allein täte das nur beim Öffnen der Seite.
 * - Ohne Service Worker vergleicht sie ihre Version mit /status und lädt bei
 *   Abweichung neu.
 * - Wartet ein neuer Service Worker, wird er sofort aktiv und die App neu geladen,
 *   außer während einer Eingabe. Dann geschieht das beim Verlassen der Erfassung
 *   oder beim nächsten Start. Der Entwurf liegt ohnehin im Gerät und bleibt erhalten.
 */

/** Der Teil von workbox-window, den die App braucht. */
export interface UpdateSource {
  addEventListener(type: 'waiting' | 'activated' | 'redundant', listener: () => void): void;
  addEventListener(type: 'controlling', listener: (event: { isUpdate?: boolean }) => void): void;
  register(): Promise<unknown>;
  update(): Promise<unknown>;
  messageSkipWaiting(): void;
}

export interface UpdaterOptions {
  /** null, wenn der Browser keinen Service Worker kann oder im Entwicklungsserver. */
  source: UpdateSource | null;
  buildId: string;
  fetchStatus: () => Promise<{ version: string; commit: string }>;
  /** Läuft gerade eine Eingabe, die ein Neuladen stören würde? */
  isBusy: () => boolean;
  reload: () => void;
  /** Schreibt einen Fehler in die Konsole, damit er beim Einrichten auffällt. */
  report: (message: string, error?: unknown) => void;
  /** Merkt sich ohne Service Worker, für welche Version schon neu geladen wurde. */
  storage: Pick<Storage, 'getItem' | 'setItem'>;
}

export interface Updater {
  start(): Promise<void>;
  check(): Promise<void>;
  /** Die Eingabe ist vorbei: Ein zurückgestelltes Update wird jetzt ausgeführt. */
  idle(): void;
}

const RELOADED_FOR = 'gradmesser.reloadedFor';
const INSTALL_FAILED =
  'Service Worker ließ sich nicht installieren. Meist fehlt eine Datei aus seiner ' +
  'Vorab-Liste (404); Einzelheiten in den Entwicklertools unter Service Worker.';

export function createUpdater(options: UpdaterOptions): Updater {
  const { source } = options;
  let waiting = false;
  let skipping = false;
  let reloadPending = false;
  let activated = false;

  function activate(): void {
    if (source === null || options.isBusy()) {
      return;
    }
    if (reloadPending) {
      reloadPending = false;
      options.reload();
    } else if (waiting && !skipping) {
      skipping = true;
      source.messageSkipWaiting();
    }
  }

  source?.addEventListener('waiting', () => {
    waiting = true;
    activate();
  });
  // Nur bei einem Wechsel neu laden, nicht bei der ersten Installation.
  source?.addEventListener('controlling', (event) => {
    if (event.isUpdate === true) {
      reloadPending = true;
      activate();
    }
  });

  // Scheitert die Installation, verwirft der Browser den Service Worker still.
  // Ein schon aktiver, der von einer neuen Version abgelöst wird, ist kein Fehler.
  source?.addEventListener('activated', () => {
    activated = true;
  });
  source?.addEventListener('redundant', () => {
    if (!activated) {
      options.report(INSTALL_FAILED);
    }
  });

  async function check(): Promise<void> {
    if (source !== null) {
      await source.update().catch(() => undefined);
      return;
    }
    let serverBuild: string;
    try {
      serverBuild = buildIdOf(await options.fetchStatus());
    } catch {
      return;
    }
    if (serverBuild === options.buildId) {
      return;
    }
    // Ohne Service Worker hilft Neuladen, weil index.html nie zwischengespeichert
    // wird. Nur einmal je Version, damit ein falsch ausgelieferter Stand nicht
    // endlos neu lädt.
    if (!options.isBusy() && options.storage.getItem(RELOADED_FOR) !== serverBuild) {
      options.storage.setItem(RELOADED_FOR, serverBuild);
      options.reload();
    }
  }

  return {
    async start() {
      if (source !== null) {
        // register() prüft beim Anmelden selbst auf eine neue Version.
        await source
          .register()
          .catch((error: unknown) =>
            options.report('Service Worker ließ sich nicht anmelden.', error),
          );
        return;
      }
      await check();
    },
    check,
    idle: activate,
  };
}

/** Während der Erfassung wird nicht neu geladen. */
export function isBusyRoute(path: string): boolean {
  return path.startsWith('/capture/');
}

interface RouteLike {
  path: string;
}

/**
 * Verbindet den Updater mit Router und Sichtbarkeit der Seite. Beim Verlassen der
 * Erfassung fragt die App selbst nach einem Update. Sonst bliebe ein während der
 * Eingabe noch nicht fertig geladenes Update bis zur nächsten Rückkehr liegen.
 */
export function connectUpdater(
  updater: Updater,
  router: { afterEach(guard: (to: RouteLike, from: RouteLike) => void): unknown },
  doc: Pick<Document, 'addEventListener' | 'visibilityState'> = document,
): void {
  router.afterEach((to, from) => {
    updater.idle();
    if (isBusyRoute(from.path) && !isBusyRoute(to.path)) {
      void updater.check();
    }
  });
  doc.addEventListener('visibilitychange', () => {
    if (doc.visibilityState === 'visible') {
      void updater.check();
    }
  });
  void updater.start();
}
