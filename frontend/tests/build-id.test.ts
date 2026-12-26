import { describe, expect, it } from 'vitest';
import { BUILD_ID, buildIdOf } from '../src/build-id';

describe('build-id', () => {
  it('setzt Version und Commit zusammen wie beim Bauen', () => {
    expect(buildIdOf({ version: '0.5.0', commit: '953738a' })).toBe('0.5.0+953738a');
  });

  it('heißt ohne Build-Angabe dev', () => {
    expect(BUILD_ID).toBe('dev');
  });
});
