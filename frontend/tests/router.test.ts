import { describe, expect, it } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { routes } from '../src/router';

describe('router', () => {
  it('führt unbekannte Adressen zur Startseite', async () => {
    const router = createRouter({ history: createMemoryHistory(), routes });

    await router.push('/gibt-es-nicht');

    expect(router.currentRoute.value.name).toBe('home');
  });
});
