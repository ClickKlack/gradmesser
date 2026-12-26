import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { sendTestMail } from '../src/api/admin';
import MailCard from '../src/components/MailCard.vue';

vi.mock('../src/api/admin', () => ({ sendTestMail: vi.fn() }));

async function clickSend() {
  const wrapper = mount(MailCard);
  await wrapper.get('button').trigger('click');
  await flushPromises();
  return wrapper;
}

describe('MailCard', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    vi.mocked(sendTestMail).mockReset();
  });

  it('meldet eine verschickte Testmail', async () => {
    vi.mocked(sendTestMail).mockResolvedValue({ kind: 'sent' });

    const wrapper = await clickSend();

    expect(wrapper.get('[role="status"]').text()).toContain('Testmail ist verschickt');
    expect(wrapper.find('[role="alert"]').exists()).toBe(false);
  });

  it('sperrt den Knopf während des Versands', async () => {
    let finish: (value: { kind: 'sent' }) => void = () => undefined;
    vi.mocked(sendTestMail).mockReturnValue(
      new Promise((resolve) => {
        finish = resolve;
      }),
    );
    const wrapper = mount(MailCard);

    await wrapper.get('button').trigger('click');

    expect(wrapper.get('button').attributes('disabled')).toBeDefined();
    expect(wrapper.get('button').text()).toBe('Wird gesendet …');
    finish({ kind: 'sent' });
    await flushPromises();
    expect(wrapper.get('button').attributes('disabled')).toBeUndefined();
  });

  it('erklärt einen fehlenden Mailzugang', async () => {
    vi.mocked(sendTestMail).mockResolvedValue({ kind: 'not_configured' });

    const wrapper = await clickSend();

    expect(wrapper.get('[role="alert"]').text()).toContain('nicht eingerichtet');
  });

  it('zeigt den Grund eines Fehlers', async () => {
    vi.mocked(sendTestMail).mockResolvedValue({ kind: 'failed', detail: 'Anmeldung abgelehnt.' });

    const wrapper = await clickSend();

    expect(wrapper.get('[role="alert"]').text()).toBe(
      'Die Testmail ließ sich nicht verschicken. Anmeldung abgelehnt.',
    );
  });

  it('meldet Verbindungsfehler', async () => {
    vi.mocked(sendTestMail).mockRejectedValue(new Error('offline'));

    const wrapper = await clickSend();

    expect(wrapper.get('[role="alert"]').text()).toContain('Keine Verbindung');
  });
});
