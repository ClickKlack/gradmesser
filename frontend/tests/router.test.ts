import { describe, expect, it } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { routes } from '../src/router';

describe('router', () => {
  it('führt unbekannte Adressen zur Startseite', async () => {
    const router = createRouter({ history: createMemoryHistory(), routes });

    await router.push('/gibt-es-nicht');

    expect(router.currentRoute.value.name).toBe('home');
  });

  it.each([
    ['/settings', 'settings'],
    ['/about', 'about'],
  ])('kennt %s', async (path, name) => {
    const router = createRouter({ history: createMemoryHistory(), routes });

    await router.push(path);

    expect(router.currentRoute.value.name).toBe(name);
  });
});
