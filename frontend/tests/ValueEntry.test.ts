import { enableAutoUnmount, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vitest';
import ValueEntry from '../src/components/ValueEntry.vue';
import { buttonWithText } from './support/buttons';

function render(props: Partial<InstanceType<typeof ValueEntry>['$props']> = {}) {
  return mount(ValueEntry, {
    props: {
      title: 'Temperatur jetzt',
      field: 'current',
      initial: undefined,
      allowMissing: true,
      ...props,
    },
    attachTo: document.body,
  });
}

async function press(wrapper: ReturnType<typeof render>, ...labels: string[]) {
  for (const label of labels) {
    const key =
      wrapper.findAll('.key').find((button) => button.text() === label) ??
      wrapper.get(`.key[aria-label="${label}"]`);
    await key.trigger('click');
  }
}

describe('ValueEntry', () => {
  enableAutoUnmount(afterEach);

  it('zeigt −3,7 groß mit Klartext und gibt Zehntel weiter', async () => {
    const wrapper = render();
    const next = buttonWithText(wrapper, 'Weiter');
    expect(next.attributes('disabled')).toBeDefined();
    expect(wrapper.get('[data-test="value"]').text()).toBe('–');

    await press(wrapper, '3', 'Komma', '7', 'Plus/Minus');

    expect(wrapper.get('[data-test="value"]').text()).toBe('\u22123,7');
    expect(wrapper.get('[data-test="spoken"]').text()).toBe('Minus 3,7 Grad');
    expect(next.attributes('disabled')).toBeUndefined();
    await next.trigger('click');
    expect(wrapper.emitted('submit')).toEqual([[-37]]);
  });

  it('löscht und lässt ungültige Werte nicht weiter', async () => {
    const wrapper = render();

    await press(wrapper, '7', '0');
    expect(buttonWithText(wrapper, 'Weiter').attributes('disabled')).toBeDefined();
    expect(wrapper.get('[data-test="spoken"]').text()).toBe('');
    await buttonWithText(wrapper, 'Weiter').trigger('click');
    expect(wrapper.emitted('submit')).toBeUndefined();

    await press(wrapper, 'Löschen');
    expect(wrapper.get('[data-test="value"]').text()).toBe('7');
  });

  it('erlaubt eine Lücke nur, wenn es erlaubt ist', async () => {
    const wrapper = render();
    await buttonWithText(wrapper, 'Wert fehlt').trigger('click');
    expect(wrapper.emitted('submit')).toEqual([[null]]);

    const strict = render({ allowMissing: false });
    expect(strict.text()).not.toContain('Wert fehlt');
  });

  it('meldet jede Änderung der getippten Ziffern', async () => {
    const wrapper = render();

    await press(wrapper, '3', 'Komma', 'Plus/Minus');

    expect(wrapper.emitted('input')).toEqual([['3'], ['3,'], ['-3,']]);
  });

  it('setzt eine angefangene Eingabe fort statt des gespeicherten Werts', () => {
    const wrapper = render({ initial: 80, initialText: '-1' });

    expect(wrapper.get('[data-test="value"]').text()).toBe('\u22121');
  });

  it('übernimmt einen vorhandenen Wert zum Korrigieren', () => {
    const wrapper = render({ initial: 0, hint: 'seit dem 16. Dezember', field: 'min' });

    expect(wrapper.get('[data-test="value"]').text()).toBe('0,0');
    expect(wrapper.text()).toContain('seit dem 16. Dezember');
    expect(wrapper.find('.value-field--min').exists()).toBe(true);
  });

  it('nimmt am PC die echte Tastatur an', async () => {
    const wrapper = render();
    for (const key of ['-', '1', '2', '.', '5', 'Backspace', '4', 'x']) {
      document.dispatchEvent(new KeyboardEvent('keydown', { key }));
    }
    await wrapper.vm.$nextTick();
    expect(wrapper.get('[data-test="value"]').text()).toBe('\u221212,4');

    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter' }));
    expect(wrapper.emitted('submit')).toEqual([[-124]]);
  });
});
