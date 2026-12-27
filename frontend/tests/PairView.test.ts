import { enableAutoUnmount, flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '../src/api/client';
import { redeemPairingCode } from '../src/api/session';
import { reminderOffered } from '../src/reminder-offer';
import { currentSession, resetSession } from '../src/session';
import PairView from '../src/views/PairView.vue';
import { mountWithRouter } from './support/mountWithRouter';

vi.mock('../src/api/session', () => ({ redeemPairingCode: vi.fn() }));

const session = {
  user: { display_name: 'Vater', role: 'recorder' as const },
  device: { id: 2, label: 'Handy' },
};

async function render() {
  const { wrapper, router } = await mountWithRouter(PairView, '/pair', true);
  return { wrapper, router };
}

describe('PairView', () => {
  // Sonst hören Ansichten früherer Tests weiter auf Strg+V im Dokument.
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.mocked(redeemPairingCode).mockReset().mockResolvedValue(session);
  });

  afterEach(() => {
    resetSession();
    window.history.replaceState(null, '', '/');
  });

  it('zeigt acht Stellen in zwei Gruppen und schaltet den Knopf erst dann frei', async () => {
    const { wrapper } = await render();
    const input = wrapper.get('input');
    const button = wrapper.get('button[type="submit"]');
    const boxes = () => wrapper.findAll('[data-test="code-box"]').map((box) => box.text());

    expect(boxes()).toEqual(['', '', '', '', '', '', '', '']);
    expect(wrapper.get('.code-dash').text()).toBe('-');

    await input.setValue('4827');
    expect(boxes()).toEqual(['4', '8', '2', '7', '', '', '', '']);
    expect(button.attributes('disabled')).toBeDefined();

    await input.setValue('4827-1536x9');
    expect(boxes()).toEqual(['4', '8', '2', '7', '1', '5', '3', '6']);
    expect((input.element as HTMLInputElement).value).toBe('48271536');
    expect(button.attributes('disabled')).toBeUndefined();
  });

  function pasteEvent(text: string | null) {
    const event = new Event('paste', { cancelable: true, bubbles: true }) as Event & {
      clipboardData: { getData: () => string } | null;
    };
    event.clipboardData = text === null ? null : { getData: () => text };
    return event;
  }

  it.each(['48271536', '4827-1536'])(
    'ersetzt mit Strg+V von %s die bisherige Eingabe',
    async (text) => {
      const { wrapper } = await render();
      const input = wrapper.get('input');
      await input.setValue('99');

      const event = pasteEvent(text);
      input.element.dispatchEvent(event);
      await wrapper.vm.$nextTick();

      expect(event.defaultPrevented).toBe(true);
      expect(
        wrapper
          .findAll('[data-test="code-box"]')
          .map((box) => box.text())
          .join(''),
      ).toBe('48271536');
      expect(wrapper.get('button[type="submit"]').attributes('disabled')).toBeUndefined();
    },
  );

  it('setzt beim Öffnen den Fokus ins Code-Feld', async () => {
    const { wrapper } = await render();

    expect(document.activeElement).toBe(wrapper.get('input').element);
  });

  it('holt den Fokus mit einem Klick auf die Seite zurück', async () => {
    const { wrapper } = await render();
    (document.activeElement as HTMLElement).blur();

    await wrapper.get('header').trigger('click');

    expect(document.activeElement).toBe(wrapper.get('input').element);
  });

  it('lässt Links ihren Klick', async () => {
    const { wrapper } = await render();
    const link = wrapper.get('a[href="/login"]');
    (link.element as HTMLElement).focus();

    await link.trigger('click');

    expect(document.activeElement).not.toBe(wrapper.get('input').element);
  });

  it('nimmt Strg+V auch außerhalb des Eingabefelds an', async () => {
    const { wrapper } = await render();

    document.dispatchEvent(pasteEvent('4827-1536'));
    await wrapper.vm.$nextTick();

    expect(
      wrapper
        .findAll('[data-test="code-box"]')
        .map((box) => box.text())
        .join(''),
    ).toBe('48271536');
  });

  it('hört nach dem Verlassen der Seite nicht mehr zu', async () => {
    const { wrapper } = await render();
    wrapper.unmount();

    const event = pasteEvent('48271536');
    document.dispatchEvent(event);

    expect(event.defaultPrevented).toBe(false);
  });

  it('ignoriert Strg+V nach erfolgreicher Anmeldung', async () => {
    const { wrapper } = await render();
    await wrapper.get('input').setValue('48271536');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    const event = pasteEvent('11112222');
    document.dispatchEvent(event);
    await wrapper.get('.page').trigger('click');

    expect(event.defaultPrevented).toBe(false);
  });

  it.each([null, 'Hallo'])('lässt anderen eingefügten Text dem Browser: %j', async (text) => {
    const { wrapper } = await render();
    const event = pasteEvent(text);

    wrapper.get('input').element.dispatchEvent(event);

    expect(event.defaultPrevented).toBe(false);
  });

  it('markiert beim Tippen die nächste Stelle', async () => {
    const { wrapper } = await render();
    const input = wrapper.get('input');

    await input.trigger('focus');
    await input.setValue('48');
    const boxes = wrapper.findAll('[data-test="code-box"]');
    expect(boxes[2]?.classes()).toContain('code-box--next');

    await input.setValue('48271536');
    expect(wrapper.findAll('[data-test="code-box"]')[7]?.classes()).toContain('code-box--next');

    await input.trigger('blur');
    expect(wrapper.find('.code-box--next').exists()).toBe(false);
  });

  it('meldet das Gerät an und bestätigt es', async () => {
    localStorage.clear();
    const { wrapper, router } = await render();
    await wrapper.get('input').setValue('48271536');

    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(redeemPairingCode).toHaveBeenCalledWith(expect.anything(), '48271536', 'Computer');
    expect(wrapper.get('[role="status"]').text()).toBe('Fertig. Dieses Gerät ist angemeldet.');
    expect(currentSession.value).toEqual(session);
    expect(reminderOffered()).toBe(true);

    await wrapper.get('button').trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.name).toBe('home');
  });

  it('übernimmt den Code aus dem Fragment, löst ihn aber nicht selbst ein', async () => {
    window.history.replaceState(null, '', '/pair#code=48271536');

    const { wrapper } = await render();
    await flushPromises();

    expect((wrapper.get('input').element as HTMLInputElement).value).toBe('48271536');
    expect(redeemPairingCode).not.toHaveBeenCalled();
    expect(window.location.hash).toBe('');
  });

  it.each([
    [
      'pairing_code_invalid',
      'Der Code passt nicht oder ist abgelaufen. Bitte einen neuen erzeugen.',
    ],
    ['device_limit_reached', 'Es sind schon fünf Geräte angemeldet.'],
    ['too_many_attempts', 'Zu viele Versuche.'],
    ['irgendwas', 'Keine Verbindung zum Server.'],
    [null, 'Keine Verbindung zum Server.'],
    ['updating', 'in einer Minute noch einmal'],
  ])('zeigt bei %s einen verständlichen Text', async (code, text) => {
    vi.mocked(redeemPairingCode).mockRejectedValue(new ApiError(422, code));
    const { wrapper } = await render();
    await wrapper.get('input').setValue('48271536');

    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain(text);
  });

  it('meldet fehlendes Netz', async () => {
    vi.mocked(redeemPairingCode).mockRejectedValue(new TypeError('offline'));
    const { wrapper } = await render();
    await wrapper.get('input').setValue('48271536');

    await wrapper.get('form').trigger('submit');
    await flushPromises();

    expect(wrapper.get('[role="alert"]').text()).toContain('Keine Verbindung');
  });

  it('verwirft die Fehlermeldung bei neuer Eingabe', async () => {
    vi.mocked(redeemPairingCode).mockRejectedValue(new ApiError(422, 'pairing_code_invalid'));
    const { wrapper } = await render();
    await wrapper.get('input').setValue('48271536');
    await wrapper.get('form').trigger('submit');
    await flushPromises();

    await wrapper.get('input').setValue('4827153');

    expect(wrapper.find('[role="alert"]').exists()).toBe(false);
  });

  it('schickt einen unvollständigen Code nicht ab', async () => {
    const { wrapper } = await render();
    await wrapper.get('input').setValue('4827');

    await wrapper.get('form').trigger('submit');

    expect(redeemPairingCode).not.toHaveBeenCalled();
  });

  it('verweist auf die Admin-Anmeldung', async () => {
    const { wrapper } = await render();

    expect(wrapper.get('a[href="/login"]').text()).toBe('Als Admin anmelden');
  });
});
