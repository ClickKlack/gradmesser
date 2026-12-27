import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '../src/api/client';
import { loginAdmin } from '../src/api/session';
import { currentSession, resetSession } from '../src/session';
import LoginView from '../src/views/LoginView.vue';
import { mountWithRouter } from './support/mountWithRouter';

vi.mock('../src/api/session', () => ({ loginAdmin: vi.fn() }));
vi.mock('../src/api/admin', () => ({ fetchRecorders: vi.fn().mockResolvedValue([]) }));

const admin = {
  user: { display_name: 'Sohn', role: 'admin' as const },
  device: { id: 1, label: 'Computer' },
};

describe('LoginView', () => {
  beforeEach(() => {
    vi.mocked(loginAdmin).mockReset().mockResolvedValue(admin);
  });

  afterEach(() => resetSession());

  it('meldet an und führt zur Verwaltung', async () => {
    const { wrapper, router } = await mountWithRouter(LoginView, '/login');
    await wrapper.get('input[type="password"]').setValue('ein-langes-passwort');

    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(loginAdmin).toHaveBeenCalledWith(expect.anything(), 'ein-langes-passwort', 'Computer');
    expect(currentSession.value).toEqual(admin);
    expect(router.currentRoute.value.name).toBe('admin');
    expect((wrapper.get('input').element as HTMLInputElement).value).toBe('');
  });

  it.each([
    ['password_invalid', 'Das Passwort stimmt nicht.'],
    ['too_many_attempts', 'Zu viele Versuche.'],
    [null, 'Keine Verbindung'],
    ['updating', 'in einer Minute noch einmal'],
  ])('zeigt bei %s einen Text', async (code, text) => {
    vi.mocked(loginAdmin).mockRejectedValue(new ApiError(401, code));
    const { wrapper } = await mountWithRouter(LoginView, '/login');
    await wrapper.get('input').setValue('falsch');

    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain(text);
  });

  it('schickt ohne Passwort nichts ab', async () => {
    const { wrapper } = await mountWithRouter(LoginView, '/login');

    await wrapper.get('form').trigger('submit');

    expect(loginAdmin).not.toHaveBeenCalled();
    expect(wrapper.get('button[type="submit"]').attributes('disabled')).toBeDefined();
  });

  it('führt zurück zur Kopplung', async () => {
    const { wrapper } = await mountWithRouter(LoginView, '/login');

    expect(wrapper.get('a[href="/pair"]').text()).toBe('Zurück');
  });
});
