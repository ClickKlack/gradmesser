import { describe, expect, it } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import type { Session } from '../src/api/session';
import { installGuard, routes } from '../src/router';

const recorder: Session = {
  user: { display_name: 'Vater', role: 'recorder' },
  device: { id: 1, label: 'Handy' },
};
const admin: Session = { ...recorder, user: { display_name: 'Sohn', role: 'admin' } };

async function navigate(path: string, session: Session | null | Error) {
  const router = installGuard(createRouter({ history: createMemoryHistory(), routes }), () =>
    session instanceof Error ? Promise.reject(session) : Promise.resolve(session),
  );
  await router.push(path);
  return router.currentRoute.value;
}

describe('Anmeldeschutz', () => {
  it.each([
    '/',
    '/settings',
    '/about',
    '/admin',
    '/devices',
    '/devices/add',
    '/capture/2026-12-20',
  ])('führt ohne Anmeldung von %s zur Kopplung', async (path) => {
    expect((await navigate(path, null)).name).toBe('pair');
  });

  it('behält den Code im Fragment beim Umleiten', async () => {
    const route = await navigate('/#code=12345678', null);

    expect(route.name).toBe('pair');
    expect(route.hash).toBe('#code=12345678');
  });

  it.each(['/pair', '/login'])('lässt %s ohne Anmeldung offen', async (path) => {
    expect((await navigate(path, null)).path).toBe(path);
  });

  it('lässt den Vater auf die Startseite', async () => {
    expect((await navigate('/', recorder)).name).toBe('home');
  });

  it('hält den Vater von der Verwaltung fern', async () => {
    expect((await navigate('/admin', recorder)).name).toBe('home');
  });

  it('lässt den Admin in die Verwaltung', async () => {
    expect((await navigate('/admin', admin)).name).toBe('admin');
  });

  it.each([
    [recorder, 'home'],
    [admin, 'admin'],
  ] as const)('führt Angemeldete weg von der Kopplung', async (session, target) => {
    expect((await navigate('/pair', session)).name).toBe(target);
    expect((await navigate('/login', session)).name).toBe(target);
  });

  it('lässt die Seite offen, wenn der Server nicht antwortet', async () => {
    expect((await navigate('/settings', new Error('offline'))).name).toBe('settings');
  });
});
