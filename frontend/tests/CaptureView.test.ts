import { enableAutoUnmount, mount } from '@vue/test-utils';
import { createRouter, createWebHistory } from 'vue-router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '../src/api/client';
import { saveReading, type Comparison, type Reading } from '../src/api/readings';
import App from '../src/App.vue';
import { routes } from '../src/router';
import { loadDraft, saveDraft } from '../src/capture-draft';
import { offlineStore } from '../src/offline';
import type { QueuedReading, QueueState } from '../src/offline/store';
import { buttonWithText } from './support/buttons';
import { mountWithRouter } from './support/mountWithRouter';
import { settle } from './support/settle';

vi.mock('../src/api/readings', () => ({ saveReading: vi.fn() }));

const UUID = '6f1c2a4e-8b3d-4c5e-9f7a-1b2c3d4e5f60';

function queued(state: QueueState): QueuedReading {
  return {
    readingDate: '2026-12-20',
    queuedAt: '2026-12-20T15:45:00.000Z',
    state,
    request: {
      client_uuid: UUID,
      version: 2,
      read_on: '2026-12-20',
      reading_time: '16:40',
      current_tenths: 80,
      min_tenths: 20,
      max_tenths: 90,
      confirmed: false,
    },
  };
}

const comparison: Comparison = {
  previous_year: { year: 2025, current_tenths: 34 },
  reference_mean: { start_year: 1996, end_year: 2025, mean_tenths: 11.6667, n: 30 },
  records: [{ field: 'min', kind: 'cold', since: 1979 }],
};
const server: Reading = {
  reading_date: '2026-12-20',
  read_on: '2026-12-20',
  reading_time: '17:05',
  current_tenths: 50,
  min_tenths: 10,
  max_tenths: 80,
  version: 1,
};

type Wrapper = Awaited<ReturnType<typeof mountWithRouter>>['wrapper'];

async function render(date = '2026-12-20') {
  const result = await mountWithRouter(App, `/capture/${date}`, true);
  await settle();
  return result;
}

async function enter(wrapper: Wrapper, keys: string[]) {
  for (const key of keys) {
    const button =
      wrapper.findAll('.key').find((candidate) => candidate.text() === key) ??
      wrapper.get(`.key[aria-label="${key}"]`);
    await button.trigger('click');
  }
  await buttonWithText(wrapper, 'Weiter').trigger('click');
}

async function enterAll(wrapper: Wrapper, current: string[], min: string[], max: string[]) {
  await enter(wrapper, current);
  await enter(wrapper, min);
  await enter(wrapper, max);
}

function lastRequest() {
  return vi.mocked(saveReading).mock.lastCall?.[2];
}

describe('CaptureView', () => {
  enableAutoUnmount(afterEach);

  beforeEach(() => {
    localStorage.clear();
    vi.useFakeTimers({ toFake: ['Date'] });
    // 16:42 Uhr in Berlin.
    vi.setSystemTime(new Date('2026-12-20T15:42:00Z'));
    vi.mocked(saveReading)
      .mockReset()
      .mockResolvedValue({ kind: 'saved', reading: server, comparison });
  });

  afterEach(() => vi.useRealTimers());

  it('führt am Ablesetag Schritt für Schritt zum Speichern', async () => {
    const { wrapper } = await render();
    expect(wrapper.text()).toContain('Sonntag, 20. Dezember');
    expect(wrapper.get('h1').text()).toBe('Temperatur jetzt');

    await enter(wrapper, ['3', 'Komma', '7', 'Plus/Minus']);
    expect(wrapper.get('h1').text()).toBe('Tiefster Wert (NT)');
    expect(wrapper.text()).toContain('seit dem 16. Dezember');
    await enter(wrapper, ['5', 'Komma', '2', 'Plus/Minus']);
    expect(wrapper.get('h1').text()).toBe('Höchster Wert (HT)');
    await enter(wrapper, ['1', 'Komma', '2']);

    const review = wrapper.get('[data-test="review"]');
    expect(review.get('[data-test="review-current"]').text()).toContain('\u22123,7 °C');
    expect(review.get('[data-test="review-min"]').text()).toContain('\u22125,2 °C');
    expect(review.get('[data-test="review-max"]').text()).toContain('1,2 °C');
    expect(review.get('[data-test="review-time"]').text()).toBe('Sonntag, 20. Dezember, 16:42 Uhr');

    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();

    expect(lastRequest()).toMatchObject({
      version: null,
      read_on: '2026-12-20',
      reading_time: '16:42',
      current_tenths: -37,
      min_tenths: -52,
      max_tenths: 12,
      confirmed: false,
    });
    expect(lastRequest()?.client_uuid).toMatch(/^[0-9a-f-]{36}$/);
    const saved = wrapper.get('[data-test="saved"]');
    expect(saved.text()).toContain('Gespeichert.');
    expect(saved.text()).toContain('Jetzt bitte das Thermometer zurücksetzen.');
    expect(saved.text()).toContain('Vor einem Jahr: 3,4 °C');
    expect(saved.text()).toContain('Langjähriges Mittel 1996–2025: 1,2 °C');
    expect(saved.text()).toContain(
      'Rekord: Der tiefste Wert war an einem 20. Dezember seit 1979 nie so tief.',
    );
    expect(saved.get('a[href="/"]').text()).toBe('Fertig');
    expect(loadDraft('2026-12-20')).toBeNull();
  });

  it('ändert aus den früheren Werten und führt dorthin zurück', async () => {
    saveDraft({
      readingDate: '2025-12-20',
      step: 'review',
      readOn: null,
      readingTime: null,
      current: 0,
      min: -40,
      max: 20,
      clientUuid: UUID,
      version: 3,
    });
    const { wrapper } = await mountWithRouter(App, '/capture/2025-12-20?from=day', true);
    await settle();

    expect(wrapper.get('[data-test="review-min"]').text()).toContain('\u22124,0 °C');
    expect(wrapper.get('a[href="/day/2025-12-20"]').text()).toBe('Zurück');
    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();

    expect(lastRequest()).toMatchObject({ client_uuid: UUID, version: 3, current_tenths: 0 });
    const saved = wrapper.get('[data-test="saved"]');
    expect(saved.text()).not.toContain('Thermometer');
    expect(saved.get('a[href="/day/2025-12-20"]').text()).toBe('Fertig');
  });

  it('kehrt nach dem Ändern an die Stelle in den früheren Werten zurück', async () => {
    saveDraft({
      readingDate: '2025-12-20',
      step: 'review',
      current: 0,
      min: -40,
      max: 20,
      clientUuid: UUID,
      version: 3,
    });
    // Nur der Browserverlauf merkt sich den Vorgänger, der Speicherverlauf nicht.
    const router = createRouter({ history: createWebHistory(), routes });
    await router.push('/history?month=2025-12');
    await router.push('/capture/2025-12-20?from=day');
    const wrapper = mount(App, { global: { plugins: [router] }, attachTo: document.body });
    await settle();

    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();
    await wrapper.get('[data-test="saved"] a').trigger('click');

    await vi.waitFor(() =>
      expect(router.currentRoute.value.fullPath).toBe('/history?month=2025-12'),
    );
  });

  it('führt ohne Herkunft mit „Fertig“ zur Startseite', async () => {
    const { wrapper, router } = await render();
    await enterAll(wrapper, ['1'], ['1'], ['1']);
    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();

    await wrapper.get('[data-test="saved"] a').trigger('click');
    await settle();

    expect(router.currentRoute.value.fullPath).toBe('/');
  });

  it('zählt die Uhrzeit beim Öffnen, nicht beim Speichern', async () => {
    const { wrapper } = await render();
    vi.setSystemTime(new Date('2026-12-20T15:45:00Z'));

    await enterAll(wrapper, ['8'], ['2'], ['9']);
    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();

    expect(lastRequest()?.reading_time).toBe('16:42');
  });

  it('lässt nur dann eine Lücke zu, wenn noch ein anderer Wert möglich ist', async () => {
    const { wrapper } = await render();

    await buttonWithText(wrapper, 'Wert fehlt').trigger('click');
    await buttonWithText(wrapper, 'Wert fehlt').trigger('click');
    expect(wrapper.get('h1').text()).toBe('Höchster Wert (HT)');
    expect(wrapper.text()).not.toContain('Wert fehlt');

    await enter(wrapper, ['4']);
    expect(wrapper.get('[data-test="review-current"]').text()).toContain('fehlt');
  });

  it('belegt Datum und Uhrzeit nach dem Stichtag mit jetzt vor', async () => {
    // 20.12., das Fenster des 15.12. reicht nur bis zum 17.12.; heute gehört zum 20.12.
    vi.setSystemTime(new Date('2026-12-21T15:42:00Z'));
    const { wrapper } = await render('2026-12-20');

    expect(wrapper.get('h1').text()).toBe('Temperatur jetzt');
    await enterAll(wrapper, ['8'], ['2'], ['9']);
    expect(wrapper.get('[data-test="review-time"]').text()).toBe('Montag, 21. Dezember, 16:42 Uhr');

    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();
    expect(lastRequest()).toMatchObject({ read_on: '2026-12-21', reading_time: '16:42' });
  });

  it('fragt vom Zettel nach dem Zeitpunkt, ohne Vorbelegung und nur im Fenster', async () => {
    const { wrapper } = await render('2026-12-15');

    expect(wrapper.get('h1').text()).toBe('Wann hast du abgelesen?');
    expect(wrapper.get('[data-test="moment"]').text()).toContain(
      'Möglich vom 13. Dezember bis 17. Dezember.',
    );
    const date = wrapper.get('input[type="date"]');
    expect(date.attributes('min')).toBe('2026-12-13');
    expect(date.attributes('max')).toBe('2026-12-17');
    expect((date.element as HTMLInputElement).value).toBe('');
    expect(buttonWithText(wrapper, 'Weiter').attributes('disabled')).toBeDefined();

    await date.setValue('2026-12-18');
    await wrapper.get('input[type="time"]').setValue('17:10');
    expect(buttonWithText(wrapper, 'Weiter').attributes('disabled')).toBeDefined();

    await date.setValue('2026-12-16');
    await buttonWithText(wrapper, 'Weiter').trigger('click');
    expect(wrapper.get('h1').text()).toBe('Temperatur jetzt');
    await enterAll(wrapper, ['8'], ['2'], ['9']);

    expect(wrapper.get('[data-test="review-time"]').text()).toBe(
      'Mittwoch, 16. Dezember, 17:10 Uhr',
    );
  });

  it('speichert „Weiß ich nicht“ als unbekannten Zeitpunkt', async () => {
    const { wrapper } = await render('2026-12-15');

    await buttonWithText(wrapper, 'Weiß ich nicht').trigger('click');
    await enterAll(wrapper, ['8'], ['2'], ['9']);

    expect(wrapper.get('[data-test="review-time"]').text()).toBe('Zeitpunkt unbekannt');
    expect(wrapper.text()).not.toContain('5 Min. früher');
    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();
    expect(lastRequest()).toMatchObject({ read_on: null, reading_time: null });
  });

  it('setzt einen vorbelegten Zeitpunkt auf der Kontrollseite auf unbekannt', async () => {
    const { wrapper } = await render();
    await enterAll(wrapper, ['8'], ['2'], ['9']);

    await wrapper.get('[data-test="review-time"]').trigger('click');
    expect((wrapper.get('input[type="date"]').element as HTMLInputElement).value).toBe(
      '2026-12-20',
    );
    expect((wrapper.get('input[type="time"]').element as HTMLInputElement).value).toBe('16:42');
    await buttonWithText(wrapper, 'Weiß ich nicht').trigger('click');

    expect(wrapper.get('[data-test="review-time"]').text()).toBe('Zeitpunkt unbekannt');
  });

  it('bietet ab der Mitte vor dem Stichtag die Eingabe mit heutigem Tag an', async () => {
    vi.setSystemTime(new Date('2026-12-23T15:42:00Z'));
    const { wrapper } = await render('2026-12-25');

    expect(wrapper.get('h1').text()).toBe('Temperatur jetzt');
    await enterAll(wrapper, ['8'], ['2'], ['9']);
    expect(wrapper.get('[data-test="review-time"]').text()).toBe(
      'Mittwoch, 23. Dezember, 16:42 Uhr',
    );
  });

  it('verschiebt die Uhrzeit auf der Kontrollseite in 5-Minuten-Schritten', async () => {
    const { wrapper } = await render();
    await enterAll(wrapper, ['8'], ['2'], ['9']);

    await buttonWithText(wrapper, '5 Min. früher').trigger('click');
    expect(wrapper.get('[data-test="review-time"]').text()).toBe(
      'Sonntag, 20. Dezember, 16:40 Uhr',
    );
    await buttonWithText(wrapper, '5 Min. später').trigger('click');
    await buttonWithText(wrapper, '5 Min. später').trigger('click');
    expect(wrapper.get('[data-test="review-time"]').text()).toBe(
      'Sonntag, 20. Dezember, 16:50 Uhr',
    );
  });

  it('korrigiert einen Wert über die Kontrollseite und kehrt dorthin zurück', async () => {
    const { wrapper } = await render();
    await enterAll(wrapper, ['8'], ['2'], ['9']);

    await wrapper.get('[data-test="review-min"]').trigger('click');
    expect(wrapper.get('h1').text()).toBe('Tiefster Wert (NT)');
    expect(wrapper.get('[data-test="value"]').text()).toBe('2,0');
    await enter(wrapper, ['Löschen', '5']);

    expect(wrapper.find('[data-test="review"]').exists()).toBe(true);
    expect(wrapper.get('[data-test="review-min"]').text()).toContain('2,5 °C');

    await wrapper.get('[data-test="review-time"]').trigger('click');
    expect(wrapper.get('h1').text()).toBe('Wann hast du abgelesen?');
  });

  it('fragt bei einem Tippfehler nach, bevor gespeichert wird', async () => {
    const { wrapper } = await render();
    await enterAll(wrapper, ['9', 'Komma', '6'], ['1'], ['4', 'Komma', '9']);

    await buttonWithText(wrapper, 'Speichern').trigger('click');
    expect(saveReading).not.toHaveBeenCalled();
    expect(wrapper.get('[data-test="confirm"]').text()).toContain(
      'Jetzt sind es 9,6 Grad, der höchste Wert ist aber nur 4,9 Grad. Stimmt das?',
    );

    await buttonWithText(wrapper, 'Ändern').trigger('click');
    expect(wrapper.find('[data-test="review"]').exists()).toBe(true);

    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await buttonWithText(wrapper, 'Stimmt so').trigger('click');
    await settle();
    expect(lastRequest()?.confirmed).toBe(true);
    expect(wrapper.find('[data-test="saved"]').exists()).toBe(true);
  });

  it('zeigt die Rückfrage des Servers und speichert nach „Stimmt so“', async () => {
    vi.mocked(saveReading).mockResolvedValueOnce({
      kind: 'confirm',
      warnings: [{ code: 'above_known_range', field: 'max', limit_tenths: 150 }],
    });
    const { wrapper } = await render();
    await enterAll(wrapper, ['8'], ['2'], ['3', '0']);

    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();
    expect(wrapper.get('[data-test="confirm"]').text()).toContain(
      'Höchster Wert 30,0 Grad: So warm war es an einem 20. Dezember noch nie, bisher nie über 15,0 Grad. Stimmt das?',
    );

    await buttonWithText(wrapper, 'Stimmt so').trigger('click');
    await settle();
    expect(vi.mocked(saveReading).mock.calls).toHaveLength(2);
    expect(lastRequest()?.confirmed).toBe(true);
  });

  it('zeigt bei einem Konflikt beide Stände und speichert auf Wunsch die eigenen', async () => {
    vi.mocked(saveReading).mockResolvedValueOnce({ kind: 'conflict', server });
    const { wrapper } = await render();
    await enterAll(wrapper, ['8'], ['2'], ['9']);
    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();
    const firstUuid = lastRequest()?.client_uuid;

    const conflict = wrapper.get('[data-test="conflict"]');
    expect(conflict.text()).toContain('Deine Werte');
    expect(conflict.text()).toContain('Temperatur jetzt: 8,0 °C');
    expect(conflict.text()).toContain('Temperatur jetzt: 5,0 °C');

    await buttonWithText(wrapper, 'Meine Werte speichern').trigger('click');
    await settle();
    expect(lastRequest()?.version).toBe(1);
    expect(lastRequest()?.client_uuid).not.toBe(firstUuid);
    expect(wrapper.find('[data-test="saved"]').exists()).toBe(true);
  });

  it('behält auf Wunsch die gespeicherten Werte', async () => {
    vi.mocked(saveReading).mockResolvedValueOnce({ kind: 'conflict', server: null });
    const { wrapper, router } = await render();
    await enterAll(wrapper, ['8'], ['2'], ['9']);
    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();
    expect(wrapper.get('[data-test="conflict"]').text()).toContain('Temperatur jetzt: –');

    await buttonWithText(wrapper, 'Gespeicherte Werte behalten').trigger('click');
    await settle();

    expect(router.currentRoute.value.path).toBe('/');
    expect(loadDraft('2026-12-20')).toBeNull();
  });

  it('speichert ohne Netz auf dem Gerät und meldet das in Klartext', async () => {
    vi.mocked(saveReading).mockRejectedValueOnce(new TypeError('offline'));
    const { wrapper } = await render();
    await enterAll(wrapper, ['8'], ['2'], ['9']);
    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();

    expect(wrapper.get('[data-test="queued"]').text()).toContain(
      'Gespeichert. Wird übertragen, sobald Internet da ist.',
    );
    expect(loadDraft('2026-12-20')).toBeNull();
    const entry = await offlineStore.get('2026-12-20');
    expect(entry?.state).toEqual({ kind: 'pending' });
    expect(entry?.request.current_tenths).toBe(80);
    expect(entry?.request.reading_time).toBe('16:42');
  });

  it('zeigt einen wartenden Eintrag beim erneuten Öffnen und lässt ihn ändern', async () => {
    await offlineStore.put(queued({ kind: 'pending' }));
    const { wrapper } = await render();
    expect(wrapper.find('[data-test="queued"]').exists()).toBe(true);

    await buttonWithText(wrapper, 'Werte ändern').trigger('click');
    await settle();

    expect(wrapper.find('[data-test="review"]').exists()).toBe(true);
    expect(wrapper.get('[data-test="review-current"]').text()).toContain('8,0 °C');
    expect(await offlineStore.get('2026-12-20')).toBeUndefined();
    expect(loadDraft('2026-12-20')?.clientUuid).not.toBe(UUID);

    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();
    expect(lastRequest()?.client_uuid).not.toBe(UUID);
    expect(lastRequest()?.version).toBe(2);
    expect(wrapper.find('[data-test="saved"]').exists()).toBe(true);
  });

  it('zeigt eine Rückfrage des Servers aus der Übertragung im Hintergrund', async () => {
    await offlineStore.put(
      queued({
        kind: 'confirm',
        warnings: [{ code: 'min_above_max', field: null, limit_tenths: null }],
      }),
    );
    const { wrapper } = await render();

    expect(wrapper.get('[data-test="confirm"]').text()).toContain('tiefste Wert');
    await buttonWithText(wrapper, 'Stimmt so').trigger('click');
    await settle();
    expect(lastRequest()).toMatchObject({ client_uuid: UUID, confirmed: true });
  });

  it('zeigt einen Konflikt aus der Übertragung im Hintergrund', async () => {
    await offlineStore.put(queued({ kind: 'conflict', server }));
    const { wrapper, router } = await render();

    expect(wrapper.get('[data-test="conflict"]').text()).toContain('Temperatur jetzt: 5,0 °C');
    await buttonWithText(wrapper, 'Gespeicherte Werte behalten').trigger('click');
    await settle();
    expect(await offlineStore.get('2026-12-20')).toBeUndefined();
    expect(router.currentRoute.value.path).toBe('/');
  });

  it('meldet eine abgelehnte Ablesung auf der Kontrollseite', async () => {
    await offlineStore.put(queued({ kind: 'rejected', code: 'future_date' }));
    const { wrapper } = await render();

    expect(wrapper.get('[data-test="rejected"]').text()).toContain('nicht angenommen');
    expect(wrapper.find('[data-test="review"]').exists()).toBe(true);
  });

  it('meldet eine Ablehnung direkt beim Speichern', async () => {
    vi.mocked(saveReading).mockRejectedValueOnce(new ApiError(422, 'future_date'));
    const { wrapper } = await render();
    await enterAll(wrapper, ['8'], ['2'], ['9']);
    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();

    expect(wrapper.get('[data-test="rejected"]').text()).toContain('nicht angenommen');
    expect((await offlineStore.get('2026-12-20'))?.state).toEqual({
      kind: 'rejected',
      code: 'future_date',
    });

    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();
    expect(wrapper.find('[data-test="rejected"]').exists()).toBe(false);
    expect(wrapper.find('[data-test="saved"]').exists()).toBe(true);
  });

  it('prüft ohne Netz gegen die gespeicherten Spannen des Stichtags', async () => {
    await offlineStore.writeCache('ranges', [
      { month: 12, slot: 4, current: [-80, 90], min: [-120, 40], max: [10, 140] },
    ]);
    const { wrapper } = await render();
    await enterAll(wrapper, ['1', '5', '0'], ['2'], ['1', '5', '0']);
    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();

    const confirm = wrapper.get('[data-test="confirm"]');
    expect(confirm.findAll('.warning-text')).toHaveLength(1);
    expect(confirm.text()).toContain('20. Dezember');
    expect(saveReading).not.toHaveBeenCalled();
  });

  it('meldet fehlende Verbindung, wenn das Gerät nichts speichern kann', async () => {
    vi.mocked(saveReading).mockRejectedValueOnce(new TypeError('offline'));
    const { wrapper } = await render();
    await enterAll(wrapper, ['8'], ['2'], ['9']);
    Object.defineProperty(globalThis, 'indexedDB', {
      value: undefined,
      configurable: true,
      writable: true,
    });
    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();

    expect(wrapper.get('[role="alert"]').text()).toContain('Keine Verbindung');
    expect(loadDraft('2026-12-20')).not.toBeNull();

    await buttonWithText(wrapper, 'Noch einmal versuchen').trigger('click');
    await settle();
    expect(wrapper.find('[data-test="saved"]').exists()).toBe(true);
  });

  it('beginnt die Eingabe auch ohne nutzbare IndexedDB', async () => {
    Object.defineProperty(globalThis, 'indexedDB', {
      value: undefined,
      configurable: true,
      writable: true,
    });
    const { wrapper } = await render();

    expect(wrapper.get('h1').text()).toBe('Temperatur jetzt');
  });

  it('behält noch nicht bestätigte Ziffern, wenn die Erfassung verlassen wird', async () => {
    const first = await render();
    await enter(first.wrapper, ['8']);
    await first.wrapper
      .findAll('.key')
      .find((button) => button.text() === '3')
      ?.trigger('click');
    await first.wrapper.get('.key[aria-label="Komma"]').trigger('click');
    first.wrapper.unmount();

    const { wrapper } = await render();
    expect(wrapper.get('h1').text()).toBe('Tiefster Wert (NT)');
    expect(wrapper.get('[data-test="value"]').text()).toBe('3,');

    await enter(wrapper, ['5']);
    expect(loadDraft('2026-12-20')?.min).toBe(35);
    expect(loadDraft('2026-12-20')?.typing).toBeUndefined();
  });

  it('macht nach einem Abbruch an derselben Stelle weiter', async () => {
    saveDraft({
      readingDate: '2026-12-20',
      step: 'max',
      readOn: '2026-12-20',
      readingTime: '16:30',
      current: 80,
      min: 20,
      clientUuid: '11111111-1111-4111-8111-111111111111',
      version: null,
    });

    const { wrapper } = await render();
    expect(wrapper.get('h1').text()).toBe('Höchster Wert (HT)');
    await enter(wrapper, ['9']);
    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();

    expect(lastRequest()).toMatchObject({
      client_uuid: '11111111-1111-4111-8111-111111111111',
      reading_time: '16:30',
      current_tenths: 80,
    });
  });

  it('zeigt die Einordnung ohne fehlende Angaben', async () => {
    vi.mocked(saveReading).mockResolvedValueOnce({
      kind: 'saved',
      reading: server,
      comparison: {
        previous_year: { year: 2025, current_tenths: null },
        reference_mean: { start_year: 1996, end_year: 2025, mean_tenths: null, n: 0 },
        records: [{ field: 'current', kind: 'warm', since: 1981 }],
      },
    });
    const { wrapper } = await render();
    await enterAll(wrapper, ['8'], ['2'], ['9']);
    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();

    const saved = wrapper.get('[data-test="saved"]').text();
    expect(saved).not.toContain('Vor einem Jahr');
    expect(saved).not.toContain('Langjähriges Mittel');
    expect(saved).toContain(
      'Rekord: Der abgelesene Wert war an einem 20. Dezember seit 1981 nie so hoch.',
    );
  });

  it('lässt die Rekordzeile ohne Rekord weg', async () => {
    vi.mocked(saveReading).mockResolvedValueOnce({
      kind: 'saved',
      reading: server,
      comparison: { ...comparison, records: [] },
    });
    const { wrapper } = await render();
    await enterAll(wrapper, ['8'], ['2'], ['9']);
    await buttonWithText(wrapper, 'Speichern').trigger('click');
    await settle();

    const saved = wrapper.get('[data-test="saved"]').text();
    expect(saved).toContain('Vor einem Jahr: 3,4 °C');
    expect(saved).not.toContain('Rekord');
  });

  it('lässt vor dem Zeitfenster nichts eintragen', async () => {
    const { wrapper } = await render('2026-12-31');

    expect(wrapper.get('[role="alert"]').text()).toBe(
      'Für diesen Tag kann noch nichts eingetragen werden.',
    );
    expect(wrapper.find('.key').exists()).toBe(false);
  });

  it('führt bei ungültigem Datum zur Startseite', async () => {
    const { router } = await render('heute');

    expect(router.currentRoute.value.path).toBe('/');
  });
});
