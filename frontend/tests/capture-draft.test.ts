import { beforeEach, describe, expect, it } from 'vitest';
import { clearDraft, loadDraft, saveDraft, type CaptureDraft } from '../src/capture-draft';

const draft: CaptureDraft = {
  readingDate: '2026-12-20',
  step: 'min',
  readOn: '2026-12-20',
  readingTime: '16:42',
  current: -37,
  min: null,
  clientUuid: 'u',
  version: null,
};

describe('Entwurf', () => {
  beforeEach(() => localStorage.clear());

  it('bleibt erhalten und lässt sich verwerfen', () => {
    saveDraft(draft);

    expect(loadDraft('2026-12-20')).toEqual(draft);
    expect(loadDraft('2026-12-25')).toBeNull();

    clearDraft('2026-12-20');
    expect(loadDraft('2026-12-20')).toBeNull();
  });

  it.each([
    'kein JSON',
    JSON.stringify(null),
    JSON.stringify({ ...draft, readingDate: '2026-12-25' }),
    JSON.stringify({ ...draft, step: 'saved' }),
    JSON.stringify({ ...draft, readingTime: '16 Uhr' }),
    JSON.stringify({ ...draft, readOn: '20.12.2026' }),
    JSON.stringify({ ...draft, current: 3.7 }),
    JSON.stringify({ ...draft, clientUuid: 1 }),
    JSON.stringify({ ...draft, version: '1' }),
    JSON.stringify({ ...draft, typing: null }),
    JSON.stringify({ ...draft, typing: '3,' }),
    JSON.stringify({ ...draft, typing: { field: 'min' } }),
    JSON.stringify({ ...draft, typing: { field: 'jetzt', text: '3' } }),
    JSON.stringify({ ...draft, typing: { field: 'min', text: '3a' } }),
    JSON.stringify({ ...draft, typing: { field: 'min', text: '-12,34' } }),
  ])('verwirft einen kaputten Entwurf: %s', (raw) => {
    localStorage.setItem('gradmesser.draft.2026-12-20', raw);

    expect(loadDraft('2026-12-20')).toBeNull();
  });

  it('merkt sich angefangene, noch nicht bestätigte Ziffern', () => {
    const typing = { field: 'min', text: '-3,' } as const;
    saveDraft({ ...draft, typing });

    expect(loadDraft('2026-12-20')?.typing).toEqual(typing);
  });

  it('akzeptiert unbekannte Uhrzeit und Version', () => {
    saveDraft({ ...draft, readOn: null, readingTime: null, version: 3 });

    expect(loadDraft('2026-12-20')).toMatchObject({ readOn: null, readingTime: null, version: 3 });
  });
});
