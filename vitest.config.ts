import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vitest/config';

export default defineConfig({
  plugins: [vue()],
  test: {
    environment: 'jsdom',
    include: ['frontend/tests/**/*.test.ts'],
    setupFiles: ['frontend/tests/support/setup.ts'],
    sequence: { shuffle: true },
    coverage: {
      provider: 'v8',
      include: ['frontend/src/**/*.{ts,vue}', 'frontend/build/**/*.ts'],
      // Das Plugin selbst verbindet nur Dateisystem und Vite; die Logik steckt in changelog.ts und licenses.ts.
      // main.ts und sw/sw.ts verdrahten nur Bausteine, deren Logik eigene Tests hat.
      exclude: [
        'frontend/src/main.ts',
        'frontend/src/sw/sw.ts',
        'frontend/src/**/*.d.ts',
        'frontend/build/about-plugin.ts',
      ],
      reportsDirectory: 'build/coverage-frontend',
      thresholds: { lines: 90 },
    },
  },
});
