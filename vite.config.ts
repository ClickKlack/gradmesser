import { existsSync, readFileSync, rmSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import vue from '@vitejs/plugin-vue';
import { defineConfig, type Plugin } from 'vite';
import { VitePWA } from 'vite-plugin-pwa';
import { aboutPlugin } from './frontend/build/about-plugin.ts';
import { devServiceWorkerPlugin } from './frontend/build/dev-service-worker.ts';

const projectRoot = fileURLToPath(new URL('.', import.meta.url));
const publicDir = fileURLToPath(new URL('./public', import.meta.url));

/**
 * Entfernt den vorigen Build aus public/, ohne index.php, .htaccess und Icons anzufassen.
 * Ein leerer Zielordner ginge nicht, weil public/ zugleich der Webroot ist.
 */
function cleanPreviousBuild(): Plugin {
  return {
    name: 'gradmesser-clean-previous-build',
    apply: 'build',
    buildStart() {
      rmSync(`${publicDir}/assets`, { recursive: true, force: true });
      rmSync(`${publicDir}/index.html`, { force: true });
      rmSync(`${publicDir}/about.json`, { force: true });
      rmSync(`${publicDir}/sw.js`, { force: true });
      rmSync(`${publicDir}/manifest.webmanifest`, { force: true });
    },
  };
}

/** Version und Commit aus build-info.json, für den Vergleich mit /status (SPEC 6.5). */
function buildId(): string {
  const path = fileURLToPath(new URL('./build-info.json', import.meta.url));
  if (!existsSync(path)) {
    return 'dev';
  }
  const info = JSON.parse(readFileSync(path, 'utf8')) as { version: string; commit: string };
  return `${info.version}+${info.commit}`;
}

/**
 * HTTPS für den Test im WLAN: Service Worker und Zwischenablage laufen nur in
 * einem sicheren Kontext. bin/dev-server setzt die Pfade, wenn local/certs/ ein
 * Zertifikat enthält (docs/dev-https.md).
 */
function https(): { https?: { cert: Buffer; key: Buffer } } {
  const cert = process.env.GRADMESSER_TLS_CERT;
  const key = process.env.GRADMESSER_TLS_KEY;
  return cert && key ? { https: { cert: readFileSync(cert), key: readFileSync(key) } } : {};
}

/**
 * Manifest und Service Worker (SPEC 3.2 und 6.1). Zwischengespeichert werden nur
 * die gebauten Dateien mit Prüfsumme im Namen, nie die Schnittstelle.
 */
function pwa() {
  return VitePWA({
    strategies: 'injectManifest',
    srcDir: 'src/sw',
    filename: 'sw.ts',
    injectRegister: false,
    manifest: {
      name: 'Gradmesser',
      short_name: 'Gradmesser',
      description: 'Temperaturen seit 1979',
      lang: 'de',
      start_url: '/',
      scope: '/',
      display: 'standalone',
      theme_color: '#0b4a6f',
      background_color: '#eef4f7',
      icons: [
        { src: '/app-icons/icon-192.png', sizes: '192x192', type: 'image/png', purpose: 'any' },
        { src: '/app-icons/icon-512.png', sizes: '512x512', type: 'image/png', purpose: 'any' },
        {
          src: '/app-icons/icon-maskable-192.png',
          sizes: '192x192',
          type: 'image/png',
          purpose: 'maskable',
        },
        {
          src: '/app-icons/icon-maskable-512.png',
          sizes: '512x512',
          type: 'image/png',
          purpose: 'maskable',
        },
      ],
    },
    injectManifest: {
      globDirectory: publicDir,
      globPatterns: ['index.html', 'assets/*.{js,css,woff2}', 'app-icons/*.{png,svg}'],
    },
    devOptions: { enabled: false },
  });
}

export default defineConfig(({ command }) => ({
  root: 'frontend',
  // Im Entwicklungsserver liefert public/ die Icons aus. Beim Bauen ist public/ das Ziel.
  publicDir: command === 'serve' ? publicDir : false,
  plugins: [vue(), cleanPreviousBuild(), aboutPlugin(projectRoot), devServiceWorkerPlugin(), pwa()],
  define: { __APP_BUILD__: JSON.stringify(buildId()) },
  build: {
    outDir: publicDir,
    emptyOutDir: false,
    assetsDir: 'assets',
  },
  preview: https(),
  server: {
    ...https(),
    fs: {
      // Nur diese Ordner ausliefern. Sonst wären über /@fs/ auch local/ und andere
      // Projektdateien lesbar, sobald der Server mit --lan im WLAN erreichbar ist.
      strict: true,
      allow: ['frontend', 'public', 'node_modules'],
    },
    proxy: {
      // bin/dev-server setzt den Port, wenn er vom Standard abweicht.
      '/api': `http://127.0.0.1:${process.env.GRADMESSER_API_PORT ?? '8080'}`,
    },
  },
}));
