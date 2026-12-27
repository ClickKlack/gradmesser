import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vitest';
import { nextTick } from 'vue';
import ConnectionFailed from '../src/components/ConnectionFailed.vue';
import { updating } from '../src/updating';

describe('ConnectionFailed', () => {
  afterEach(() => {
    updating.value = false;
  });

  it('meldet den Ausfall als Fehler', () => {
    const wrapper = mount(ConnectionFailed, { attrs: { 'data-test': 'failed' } });

    const notice = wrapper.get('[data-test="failed"]');
    expect(notice.attributes('role')).toBe('alert');
    expect(notice.text()).toBe('Keine Verbindung zum Server. Bitte später noch einmal versuchen.');
  });

  it('schweigt, solange der Server aktualisiert wird', async () => {
    const wrapper = mount(ConnectionFailed);

    updating.value = true;
    await nextTick();

    expect(wrapper.find('p').exists()).toBe(false);
  });
});
