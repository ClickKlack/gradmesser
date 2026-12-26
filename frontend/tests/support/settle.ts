import { flushPromises } from '@vue/test-utils';

/**
 * Wartet, bis IndexedDB und Promises fertig sind. fake-indexeddb antwortet über
 * setImmediate, das reicht flushPromises allein nicht.
 */
export async function settle(rounds = 30): Promise<void> {
  for (let round = 0; round < rounds; round += 1) {
    await new Promise<void>((resolve) => setImmediate(resolve));
    await flushPromises();
  }
}
