import { describe, expect, it, vi } from 'vitest';
import { fetchAbout } from '../src/api/about';
import { aboutFixture } from './support/aboutFixture';

function respond(body: unknown, status = 200): typeof fetch {
  return vi.fn(async () => new Response(JSON.stringify(body), { status }));
}

describe('fetchAbout', () => {
  it('liefert die beim Bauen erzeugten Angaben', async () => {
    const fetchFn = respond(aboutFixture);

    await expect(fetchAbout(fetchFn)).resolves.toEqual(aboutFixture);
    expect(fetchFn).toHaveBeenCalledWith('/about.json', {
      headers: { Accept: 'application/json' },
    });
  });

  it('meldet Fehlerstatus', async () => {
    await expect(fetchAbout(respond({}, 404))).rejects.toThrow('404');
  });

  it.each([
    null,
    'Text',
    { ...aboutFixture, build: null },
    { ...aboutFixture, changelog: {} },
    { ...aboutFixture, libraries: undefined },
    { ...aboutFixture, libraries: { backend: [] } },
  ])('lehnt unerwartetes Format ab: %j', async (body) => {
    await expect(fetchAbout(respond(body))).rejects.toThrow('unerwartetes Format');
  });
});
