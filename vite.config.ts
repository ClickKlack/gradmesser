import { rmSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import vue from '@vitejs/plugin-vue';
import { defineConfig, type Plugin } from 'vite';
import { aboutPlugin } from './frontend/build/about-plugin.ts';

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
    },
  };
}

export default defineConfig(({ command }) => ({
  root: 'frontend',
  // Im Entwicklungsserver liefert public/ die Icons aus. Beim Bauen ist public/ das Ziel.
  publicDir: command === 'serve' ? publicDir : false,
  plugins: [vue(), cleanPreviousBuild(), aboutPlugin(projectRoot)],
  build: {
    outDir: publicDir,
    emptyOutDir: false,
    assetsDir: 'assets',
  },
  server: {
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
