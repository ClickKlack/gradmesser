import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cancelPairingCode, createPairingCode, fetchRecorders } from '../src/api/admin';
import { logout } from '../src/api/session';
import { currentSession, resetSession, setSession } from '../src/session';
import AdminView from '../src/views/AdminView.vue';
import { mountWithRouter } from './support/mountWithRouter';

vi.mock('../src/api/admin', () => ({
  fetchRecorders: vi.fn(),
  createPairingCode: vi.fn(),
  cancelPairingCode: vi.fn(),
}));
vi.mock('../src/api/session', () => ({ logout: vi.fn() }));

async function render() {
  const result = await mountWithRouter(AdminView, '/admin');
  await flushPromises();
  return result;
}

function buttonWithText(wrapper: Awaited<ReturnType<typeof render>>['wrapper'], text: string) {
  const button = wrapper.findAll('button').find((candidate) => candidate.text() === text);
  if (button === undefined) {
    throw new Error(`Kein Knopf „${text}“`);
  }
  return button;
}

describe('AdminView', () => {
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval', 'Date'] });
    vi.setSystemTime(new Date('2027-03-14T15:00:00Z'));
    vi.mocked(fetchRecorders)
      .mockReset()
      .mockResolvedValue([{ id: 4, display_name: 'Vater' }]);
    vi.mocked(createPairingCode)
      .mockReset()
      .mockResolvedValue({ code: '48271536', expires_in_seconds: 900 });
    vi.mocked(cancelPairingCode).mockReset().mockResolvedValue();
    vi.mocked(logout).mockReset().mockResolvedValue();
  });

  afterEach(() => {
    vi.useRealTimers();
    resetSession();
  });

  it('zeigt den Code groß mit Restzeit', async () => {
    const { wrapper } = await render();

    await buttonWithText(wrapper, 'Code erzeugen').trigger('click');
    await flushPromises();

    expect(createPairingCode).toHaveBeenCalledWith(expect.anything(), 4);
    expect(wrapper.get('[data-test="code"]').text()).toBe('4827-1536');
    expect(wrapper.text()).toContain('Code für Vater');
    expect(wrapper.text()).toContain('Noch 15:00 Min. gültig');

    await vi.advanceTimersByTimeAsync(61_000);
    expect(wrapper.text()).toContain('Noch 13:59 Min. gültig');
  });

  it('kopiert den Code mit Bindestrich und bestätigt es', async () => {
    const writeText = vi.fn().mockResolvedValue(undefined);
    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
    const { wrapper } = await render();
    await buttonWithText(wrapper, 'Code erzeugen').trigger('click');
    await flushPromises();

    await buttonWithText(wrapper, 'Kopieren').trigger('click');
    await flushPromises();

    expect(writeText).toHaveBeenCalledWith('4827-1536');
    expect(wrapper.get('[role="status"]').text()).toBe('Code kopiert.');

    await buttonWithText(wrapper, 'Abbrechen').trigger('click');
    await buttonWithText(wrapper, 'Code erzeugen').trigger('click');
    await flushPromises();
    expect(wrapper.find('[role="status"]').exists()).toBe(false);
  });

  it('bittet ums Abschreiben, wenn Kopieren nicht geht', async () => {
    const writeText = vi.fn().mockRejectedValue(new Error('nicht erlaubt'));
    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
    const { wrapper } = await render();
    await buttonWithText(wrapper, 'Code erzeugen').trigger('click');
    await flushPromises();

    await buttonWithText(wrapper, 'Kopieren').trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toBe(
      'Kopieren geht hier nicht. Bitte den Code abschreiben.',
    );
  });

  it('meldet den Ablauf und bietet einen neuen Code an', async () => {
    const { wrapper } = await render();
    await buttonWithText(wrapper, 'Code erzeugen').trigger('click');
    await flushPromises();

    await vi.advanceTimersByTimeAsync(900_000);

    expect(wrapper.find('[data-test="code"]').exists()).toBe(false);
    expect(wrapper.get('[role="alert"]').text()).toBe('Der Code ist abgelaufen.');
    await buttonWithText(wrapper, 'Neuen Code erzeugen').trigger('click');
    await flushPromises();
    expect(createPairingCode).toHaveBeenCalledTimes(2);
    expect(wrapper.text()).toContain('Noch 15:00 Min. gültig');
  });

  it('verwirft den Code mit Abbrechen', async () => {
    const { wrapper } = await render();
    await buttonWithText(wrapper, 'Code erzeugen').trigger('click');
    await flushPromises();

    await buttonWithText(wrapper, 'Abbrechen').trigger('click');
    await flushPromises();

    expect(cancelPairingCode).toHaveBeenCalledWith(expect.anything(), 4);
    expect(wrapper.find('[data-test="code"]').exists()).toBe(false);
    expect(wrapper.text()).toContain('Code erzeugen');
  });

  it('meldet Fehler beim Abbrechen', async () => {
    vi.mocked(cancelPairingCode).mockRejectedValue(new Error('offline'));
    const { wrapper } = await render();
    await buttonWithText(wrapper, 'Code erzeugen').trigger('click');
    await flushPromises();

    await buttonWithText(wrapper, 'Abbrechen').trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain('Keine Verbindung');
  });

  it('meldet Fehler beim Erzeugen', async () => {
    vi.mocked(createPairingCode).mockRejectedValue(new Error('offline'));
    const { wrapper } = await render();

    await buttonWithText(wrapper, 'Code erzeugen').trigger('click');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain('Keine Verbindung');
  });

  it('erklärt, wenn noch kein Benutzer angelegt ist', async () => {
    vi.mocked(fetchRecorders).mockResolvedValue([]);

    const { wrapper } = await render();

    expect(wrapper.text()).toContain('bin/create-user --role=recorder');
  });

  it('meldet, wenn die Liste nicht lädt', async () => {
    vi.mocked(fetchRecorders).mockRejectedValue(new Error('offline'));

    const { wrapper } = await render();

    expect(wrapper.get('[role="alert"]').text()).toContain('Keine Verbindung');
  });

  it('meldet ab und führt zur Kopplung', async () => {
    setSession({ user: { display_name: 'Sohn', role: 'admin' }, device: { id: 1, label: 'PC' } });
    const { wrapper, router } = await render();

    await buttonWithText(wrapper, 'Abmelden').trigger('click');
    await flushPromises();

    expect(logout).toHaveBeenCalled();
    expect(currentSession.value).toBeNull();
    expect(router.currentRoute.value.name).toBe('pair');
  });

  it('räumt den Zähler beim Verlassen auf', async () => {
    const { wrapper } = await render();
    await buttonWithText(wrapper, 'Code erzeugen').trigger('click');
    await flushPromises();

    wrapper.unmount();

    expect(vi.getTimerCount()).toBe(0);
  });
});
