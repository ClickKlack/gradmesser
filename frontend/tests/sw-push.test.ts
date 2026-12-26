import { describe, expect, it, vi } from 'vitest';
import { createOfflineStore, type QueuedReading } from '../src/offline/store';
import { openNoticeTarget, pushNotice, readPushData } from '../src/sw/push';
import { settle } from './support/settle';

function queued(readingDate: string): QueuedReading {
  return {
    readingDate,
    request: {
      client_uuid: '00000000-0000-4000-8000-000000000001',
      version: null,
      read_on: readingDate,
      reading_time: '16:58',
      current_tenths: 12,
      min_tenths: null,
      max_tenths: null,
      confirmed: false,
    },
    queuedAt: `${readingDate}T15:58:00Z`,
    state: { kind: 'pending' },
  };
}

describe('Push im Service Worker', () => {
  it('zeigt die Testnachricht', async () => {
    await expect(
      pushNotice({ kind: 'test', reading_date: null }, createOfflineStore('t1')),
    ).resolves.toEqual({
      title: 'Gradmesser',
      body: 'Erinnerungen sind eingeschaltet. So sieht eine Erinnerung aus.',
      url: '/',
      tag: 'gradmesser-test',
    });
  });

  it('erinnert vor der Ablesezeit mit dem Vorlauf und öffnet die Eingabe', async () => {
    const notice = await pushNotice(
      { kind: 'before', reading_date: '2027-03-15', lead_minutes: 15 },
      createOfflineStore('t2'),
    );

    expect(notice).toEqual({
      title: 'Gradmesser',
      body: 'In 15 Minuten ist Ablesezeit',
      url: '/capture/2027-03-15',
      tag: 'gradmesser-2027-03-15',
    });
  });

  it('erinnert ohne Vorlauf allgemein', async () => {
    const notice = await pushNotice(
      { kind: 'before', reading_date: '2027-03-15' },
      createOfflineStore('t3'),
    );

    expect(notice?.body).toBe('Bald ist Ablesezeit');
  });

  it('erinnert am Abend an fehlende Werte', async () => {
    const notice = await pushNotice(
      { kind: 'after', reading_date: '2027-03-15' },
      createOfflineStore('t4'),
    );

    expect(notice?.body).toBe('Die Werte von heute fehlen noch');
  });

  it('meldet bereits erfasste, noch nicht übertragene Werte', async () => {
    const store = createOfflineStore('t5');
    await store.put(queued('2027-03-15'));
    await settle();

    const notice = await pushNotice({ kind: 'after', reading_date: '2027-03-15' }, store);

    expect(notice).toMatchObject({
      body: 'Werte sind eingetragen und werden noch übertragen',
      url: '/',
    });
  });

  it.each([
    null,
    'text',
    { kind: 'alarm', reading_date: '2027-03-15' },
    { kind: 'before', reading_date: null },
    { kind: 'after', reading_date: '15.03.2027' },
  ])('zeigt nichts für unbekannten Inhalt: %j', async (data) => {
    await expect(pushNotice(data, createOfflineStore('t6'))).resolves.toBeNull();
  });

  it('liest den Inhalt und übergeht kaputtes JSON', () => {
    expect(readPushData(() => ({ kind: 'test' }))).toEqual({ kind: 'test' });
    expect(readPushData(() => undefined)).toBeNull();
    expect(
      readPushData(() => {
        throw new SyntaxError('kein JSON');
      }),
    ).toBeNull();
  });

  it('nutzt ein offenes Fenster, sonst ein neues', async () => {
    const client = {
      url: '/',
      focus: vi.fn().mockResolvedValue(undefined),
      navigate: vi.fn().mockResolvedValue(undefined),
    };
    const openWindow = vi.fn().mockResolvedValue(undefined);

    await openNoticeTarget('/capture/2027-03-15', [client], openWindow);
    expect(client.navigate).toHaveBeenCalledWith('/capture/2027-03-15');
    expect(client.focus).toHaveBeenCalled();
    expect(openWindow).not.toHaveBeenCalled();

    await openNoticeTarget('/', [], openWindow);
    expect(openWindow).toHaveBeenCalledWith('/');
  });
});
