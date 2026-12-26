import { describe, expect, it } from 'vitest';
import { createUuid } from '../src/uuid';

describe('createUuid', () => {
  it('setzt Version 4 und Variante, auch bei lauter Einsen', () => {
    expect(createUuid((bytes) => bytes.fill(0xff))).toBe('ffffffff-ffff-4fff-bfff-ffffffffffff');
    expect(createUuid((bytes) => bytes.fill(0))).toBe('00000000-0000-4000-8000-000000000000');
  });

  it('nutzt ohne Vorgabe den Zufall des Browsers', () => {
    const first = createUuid();

    expect(first).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
    expect(createUuid()).not.toBe(first);
  });
});
