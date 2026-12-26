import { ApiError, type ApiClient } from './client';

/** Ergebnis der Testnachricht nach dem Einschalten; null ohne Test. */
export type TestPushResult = 'sent' | 'failed' | 'expired' | null;

export interface SubscriptionData {
  endpoint: string;
  keys: { p256dh: string; auth: string };
}

export async function subscribePush(
  client: ApiClient,
  subscription: SubscriptionData,
  test: boolean,
): Promise<TestPushResult> {
  const data = await client.request('POST', '/push/subscription', { ...subscription, test });
  const result = (data as { test?: unknown } | null)?.test;
  if (result !== null && result !== 'sent' && result !== 'failed' && result !== 'expired') {
    throw new ApiError(200, 'unexpected_response');
  }
  return result;
}

export async function unsubscribePush(client: ApiClient): Promise<void> {
  await client.request('DELETE', '/push/subscription');
}
