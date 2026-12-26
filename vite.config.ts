import { rmSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import vue from '@vitejs/plugin-vue';
import { defineConfig, type Plugin } from 'vite';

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
    },
  };
}

export default defineConfig(({ command }) => ({
  root: 'frontend',
  // Im Entwicklungsserver liefert public/ die Icons aus. Beim Bauen ist public/ das Ziel.
  publicDir: command === 'serve' ? publicDir : false,
  plugins: [vue(), cleanPreviousBuild()],
  build: {
    outDir: publicDir,
    emptyOutDir: false,
    assetsDir: 'assets',
  },
  server: {
    proxy: {
      '/api': 'http://127.0.0.1:8080',
    },
  },
}));
