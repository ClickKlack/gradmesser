/**
 * Angefangener Eintrag auf dem Gerät (SPEC 5.2): Beim nächsten Öffnen geht es an
 * derselben Stelle weiter. undefined heißt „noch nicht eingegeben“, null „Wert fehlt“.
 */

export type CaptureStep = 'time' | 'current' | 'min' | 'max' | 'review';

/** Getippte, noch nicht mit „Weiter“ bestätigte Ziffern eines Werts. */
export interface TypingState {
  field: 'current' | 'min' | 'max';
  text: string;
}

export interface CaptureDraft {
  readingDate: string;
  step: CaptureStep;
  /** Echter Tag der Ablesung, null = „Weiß ich nicht“, undefined = noch offen. */
  readOn?: string | null | undefined;
  /** Echte Ablesezeit HH:MM, null = „Weiß ich nicht“, undefined = noch offen. */
  readingTime?: string | null | undefined;
  current?: number | null | undefined;
  min?: number | null | undefined;
  max?: number | null | undefined;
  clientUuid: string;
  /** Version des Serverstands, wenn eine vorhandene Ablesung geändert wird. */
  version: number | null;
  /**
   * Auch halb getippte Werte überstehen Schließen und Update der App (SPEC 6.5).
   */
  typing?: TypingState | undefined;
}

const PREFIX = 'gradmesser.draft.';
const STEPS: CaptureStep[] = ['time', 'current', 'min', 'max', 'review'];

/** Zwischenstände, wie sie das Tastenfeld erzeugt, etwa „-“, „3,“ oder „-12,5“. */
const TYPING_TEXT = /^-?\d{0,2}(,\d?)?$/;
const TYPING_FIELDS = ['current', 'min', 'max'];

function isTyping(value: unknown): boolean {
  if (value === undefined) {
    return true;
  }
  if (typeof value !== 'object' || value === null) {
    return false;
  }
  const typing = value as Record<string, unknown>;
  return (
    TYPING_FIELDS.includes(typing.field as string) &&
    typeof typing.text === 'string' &&
    TYPING_TEXT.test(typing.text)
  );
}

function isValue(value: unknown): boolean {
  return value === undefined || value === null || Number.isInteger(value);
}

function isDraft(value: unknown, readingDate: string): value is CaptureDraft {
  if (typeof value !== 'object' || value === null) {
    return false;
  }
  const draft = value as Record<string, unknown>;
  return (
    draft.readingDate === readingDate &&
    STEPS.includes(draft.step as CaptureStep) &&
    (draft.readOn === undefined ||
      draft.readOn === null ||
      (typeof draft.readOn === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(draft.readOn))) &&
    (draft.readingTime === undefined ||
      draft.readingTime === null ||
      (typeof draft.readingTime === 'string' && /^\d{2}:\d{2}$/.test(draft.readingTime))) &&
    isValue(draft.current) &&
    isValue(draft.min) &&
    isValue(draft.max) &&
    typeof draft.clientUuid === 'string' &&
    (draft.version === null || Number.isInteger(draft.version)) &&
    isTyping(draft.typing)
  );
}

export function loadDraft(
  readingDate: string,
  storage: Storage = localStorage,
): CaptureDraft | null {
  const raw = storage.getItem(PREFIX + readingDate);
  if (raw === null) {
    return null;
  }
  try {
    const parsed: unknown = JSON.parse(raw);
    return isDraft(parsed, readingDate) ? parsed : null;
  } catch {
    return null;
  }
}

export function saveDraft(draft: CaptureDraft, storage: Storage = localStorage): void {
  storage.setItem(PREFIX + draft.readingDate, JSON.stringify(draft));
}

export function clearDraft(readingDate: string, storage: Storage = localStorage): void {
  storage.removeItem(PREFIX + readingDate);
}
