import { flushPromises } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { routes } from '../src/router';
import { currentSession, resetSession, setSession } from '../src/session';
import { handleSignedOut } from '../src/signed-out';

async function routerAt(path: string) {
  const router = createRouter({ history: createMemoryHistory(), routes });
  await router.push(path);
  return router;
}

describe('handleSignedOut', () => {
  afterEach(() => resetSession());

  it('vergisst die Anmeldung und führt zur Kopplung, wenn das Gerät gesperrt wurde', async () => {
    setSession({
      user: { display_name: 'Vater', role: 'recorder' },
      device: { id: 2, label: 'Handy' },
    });
    const router = await routerAt('/devices');

    handleSignedOut(router);
    await flushPromises();

    expect(currentSession.value).toBeNull();
    expect(router.currentRoute.value.name).toBe('pair');
  });

  it('tut nichts, solange keine Anmeldung bekannt ist', async () => {
    const router = await routerAt('/login');

    handleSignedOut(router);
    await flushPromises();

    expect(router.currentRoute.value.name).toBe('login');
  });
});
