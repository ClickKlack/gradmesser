import type { VueWrapper } from '@vue/test-utils';

/** Findet einen Knopf an seiner Beschriftung, so wie der Mensch ihn sucht. */
export function buttonWithText(wrapper: VueWrapper, text: string) {
  const button = wrapper.findAll('button').find((candidate) => candidate.text() === text);
  if (button === undefined) {
    throw new Error(`Kein Knopf „${text}“`);
  }
  return button;
}
