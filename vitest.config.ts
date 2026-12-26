import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vitest/config';

export default defineConfig({
  plugins: [vue()],
  test: {
    environment: 'jsdom',
    include: ['frontend/tests/**/*.test.ts'],
    sequence: { shuffle: true },
    coverage: {
      provider: 'v8',
      include: ['frontend/src/**/*.{ts,vue}'],
      exclude: ['frontend/src/main.ts', 'frontend/src/**/*.d.ts'],
      reportsDirectory: 'build/coverage-frontend',
      thresholds: { lines: 90 },
    },
  },
});
