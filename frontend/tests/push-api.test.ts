import { describe, expect, it, vi } from 'vitest';
import type { ApiClient } from '../src/api/client';
import { subscribePush, unsubscribePush } from '../src/api/push';

const subscription = { endpoint: 'https://push.example.org/x', keys: { p256dh: 'p', auth: 'a' } };

function client(result: unknown): ApiClient & { request: ReturnType<typeof vi.fn> } {
  return { request: vi.fn().mockResolvedValue(result) };
}

describe('Push-Schnittstelle', () => {
  it.each(['sent', 'failed', 'expired', null])('liefert das Testergebnis %s', async (test) => {
    const api = client({ subscribed: true, test });

    await expect(subscribePush(api, subscription, test !== null)).resolves.toBe(test);
    expect(api.request).toHaveBeenCalledWith('POST', '/push/subscription', {
      ...subscription,
      test: test !== null,
    });
  });

  it.each([null, {}, { test: 'ok' }])('lehnt unerwartete Antwort ab: %j', async (body) => {
    await expect(subscribePush(client(body), subscription, true)).rejects.toMatchObject({
      code: 'unexpected_response',
    });
  });

  it('schaltet aus', async () => {
    const api = client({ subscribed: false });

    await unsubscribePush(api);

    expect(api.request).toHaveBeenCalledWith('DELETE', '/push/subscription');
  });
});
