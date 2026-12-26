<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { SlotRange } from '../api/ranges';
import type { Comparison, Reading, ReadingRequest } from '../api/readings';
import { periodStart, readingWindow, slotOf } from '../calendar';
import {
  clearDraft,
  loadDraft,
  saveDraft,
  type CaptureDraft,
  type CaptureStep,
} from '../capture-draft';
import ValueEntry from '../components/ValueEntry.vue';
import { formatDayMonth, formatTenths, formatWeekdayDayMonth, roundTenths } from '../format';
import { t } from '../i18n';
import type { TextKey } from '../locales/de';
import { offlineStore, syncer } from '../offline';
import { readCachedRanges } from '../offline/due-cache';
import type { QueuedReading } from '../offline/store';
import {
  localWarnings,
  rangeWarnings,
  warningText,
  type Values,
  type Warning,
} from '../plausibility';
import { berlinClock } from '../target-time';
import { createUuid } from '../uuid';
import { shiftTime } from '../capture-time';
import { goBack } from '../go-back';

const props = defineProps<{ date: string }>();
const router = useRouter();
// Aus „Frühere Werte“ geändert: zurück zum Stichtag. Dort steht niemand am
// Thermometer, der Hinweis zum Zurücksetzen entfällt.
const fromHistory = useRoute().query.from === 'day';
const exitTo = fromHistory ? `/day/${props.date}` : '/';

/** Aus „Frühere Werte“ zurück an dieselbe Stelle, sonst zur Startseite. */
function leave(event: MouseEvent, navigate: (event: MouseEvent) => unknown): void {
  if (fromHistory) {
    event.preventDefault();
    void goBack(router, exitTo);
  } else {
    void navigate(event);
  }
}

type Field = 'current' | 'min' | 'max';
type Screen =
  | { kind: 'loading' }
  | { kind: 'step' }
  | { kind: 'queued' }
  | { kind: 'confirm'; warnings: Warning[] }
  | { kind: 'conflict'; server: Reading | null }
  | { kind: 'saved'; comparison: Comparison }
  | { kind: 'failed' };

const clock = berlinClock(new Date());
const window = readingWindow(props.date);
const isFuture = window.start > clock.date;
// Der echte Tag der Ablesung liegt im Zeitfenster und nicht in der Zukunft (SPEC 4).
const latestReadDay = window.end < clock.date ? window.end : clock.date;
const inWindowNow = clock.date >= window.start && clock.date <= window.end;

function newDraft(): CaptureDraft {
  // Vor Ort zählt der Moment, in dem „Werte eintragen“ angetippt wurde (SPEC 5.2).
  // Liegt jetzt nicht im Fenster, wird vom Zettel nachgetragen: ohne Vorbelegung.
  return {
    readingDate: props.date,
    step: inWindowNow ? 'current' : 'time',
    readOn: inWindowNow ? clock.date : undefined,
    readingTime: inWindowNow ? clock.time : undefined,
    clientUuid: createUuid(),
    version: null,
  };
}

const draft = ref<CaptureDraft>(loadDraft(props.date) ?? newDraft());
const screen = ref<Screen>({ kind: 'loading' });
const rejected = ref(false);
const range = ref<SlotRange | undefined>(undefined);
const saving = ref(false);
const confirmed = ref(false);
const backToReview = ref(false);
const dateInput = ref(draft.value.readOn ?? '');
const timeInput = ref(draft.value.readingTime ?? '');
const momentValid = computed(
  () =>
    /^\d{4}-\d{2}-\d{2}$/.test(dateInput.value) &&
    dateInput.value >= window.start &&
    dateInput.value <= latestReadDay &&
    /^\d{2}:\d{2}$/.test(timeInput.value),
);

const values = computed<Values>(() => ({
  current: draft.value.current ?? null,
  min: draft.value.min ?? null,
  max: draft.value.max ?? null,
}));
const since = computed(() => t('captureSince', { date: formatDayMonth(periodStart(props.date)) }));

const STEP_TITLES: Record<Field, TextKey> = {
  current: 'captureStepCurrent',
  min: 'captureStepMin',
  max: 'captureStepMax',
};
const FIELDS: Field[] = ['current', 'min', 'max'];
const NEXT: Record<CaptureStep, CaptureStep> = {
  time: 'current',
  current: 'min',
  min: 'max',
  max: 'review',
  review: 'review',
};

function update(changes: Partial<CaptureDraft>): void {
  draft.value = { ...draft.value, ...changes };
  saveDraft(draft.value);
}

function advance(): void {
  update({ step: backToReview.value ? 'review' : NEXT[draft.value.step] });
  backToReview.value = draft.value.step !== 'review' && backToReview.value;
}

function goTo(step: CaptureStep): void {
  backToReview.value = true;
  dateInput.value = draft.value.readOn ?? '';
  timeInput.value = draft.value.readingTime ?? '';
  update({ step });
  screen.value = { kind: 'step' };
}

/**
 * Mindestens ein Wert ist nötig: Eine Lücke geht, solange nicht alle anderen
 * Werte schon fehlen. Noch nicht eingegebene Werte zählen als möglich.
 */
function allowMissing(field: Field): boolean {
  return FIELDS.some((other) => other !== field && draft.value[other] !== null);
}

function submitValue(field: Field, value: number | null): void {
  update({ [field]: value, typing: undefined });
  advance();
}

/** Jede getippte Ziffer kommt sofort in den Entwurf auf dem Gerät. */
function typed(field: Field, text: string): void {
  update({ typing: { field, text } });
}

function typingText(field: Field): string | undefined {
  return draft.value.typing?.field === field ? draft.value.typing.text : undefined;
}

function submitMoment(known: boolean): void {
  update(
    known
      ? { readOn: dateInput.value, readingTime: timeInput.value }
      : { readOn: null, readingTime: null },
  );
  advance();
}

/** Entwurf aus einem Eintrag der Warteschlange, um ihn zu prüfen oder zu ändern. */
function draftFrom(request: ReadingRequest): CaptureDraft {
  return {
    readingDate: props.date,
    step: 'review',
    readOn: request.read_on,
    readingTime: request.reading_time,
    current: request.current_tenths,
    min: request.min_tenths,
    max: request.max_tenths,
    clientUuid: request.client_uuid,
    version: request.version,
  };
}

/** Zeigt, was mit einem schon gespeicherten Eintrag ist (SPEC 5.6). */
function resume(entry: QueuedReading): void {
  draft.value = draftFrom(entry.request);
  confirmed.value = entry.request.confirmed;
  const state = entry.state;
  if (state.kind === 'pending') {
    screen.value = { kind: 'queued' };
  } else if (state.kind === 'confirm') {
    screen.value = { kind: 'confirm', warnings: state.warnings };
  } else if (state.kind === 'conflict') {
    screen.value = { kind: 'conflict', server: state.server };
  } else {
    rejected.value = true;
    screen.value = { kind: 'step' };
  }
}

onMounted(async () => {
  const [entry, ranges] = await Promise.all([
    offlineStore.get(props.date).catch(() => undefined),
    readCachedRanges(offlineStore).catch(() => null),
  ]);
  const { month, slot } = slotOf(props.date);
  range.value = ranges?.find((candidate) => candidate.month === month && candidate.slot === slot);
  if (entry === undefined) {
    screen.value = { kind: 'step' };
  } else {
    resume(entry);
  }
});

function request(): ReadingRequest {
  return {
    client_uuid: draft.value.clientUuid,
    version: draft.value.version,
    read_on: draft.value.readOn ?? null,
    reading_time: draft.value.readingTime ?? null,
    current_tenths: values.value.current,
    min_tenths: values.value.min,
    max_tenths: values.value.max,
    confirmed: confirmed.value,
  };
}

async function save(withConfirmation: boolean): Promise<void> {
  confirmed.value = confirmed.value || withConfirmation;
  const local = [...localWarnings(values.value), ...rangeWarnings(values.value, range.value)];
  if (local.length > 0 && !confirmed.value) {
    screen.value = { kind: 'confirm', warnings: local };
    return;
  }
  saving.value = true;
  rejected.value = false;
  const outcome = await syncer.submit(props.date, request(), new Date());
  saving.value = false;
  if (outcome.kind === 'saved' || outcome.kind === 'offline' || outcome.kind === 'signedOut') {
    // Ab hier hält die Warteschlange die Werte, der Entwurf wird nicht mehr gebraucht.
    clearDraft(props.date);
  }
  if (outcome.kind === 'saved') {
    screen.value = { kind: 'saved', comparison: outcome.comparison };
  } else if (outcome.kind === 'offline' || outcome.kind === 'signedOut') {
    screen.value = { kind: 'queued' };
  } else if (outcome.kind === 'confirm') {
    screen.value = { kind: 'confirm', warnings: outcome.warnings };
  } else if (outcome.kind === 'conflict') {
    screen.value = { kind: 'conflict', server: outcome.server };
  } else if (outcome.kind === 'rejected') {
    rejected.value = true;
    screen.value = { kind: 'step' };
    update({ step: 'review' });
  } else {
    screen.value = { kind: 'failed' };
  }
}

/**
 * Zurück zur Kontrollseite. Ein Eintrag, der in der Warteschlange auf eine
 * Antwort wartet, wird dabei wieder zum Entwurf: Gesendet wird erst nach dem
 * nächsten Speichern, mit neuem Vorgang.
 */
async function change(): Promise<void> {
  const previous = draft.value.clientUuid;
  confirmed.value = false;
  screen.value = { kind: 'step' };
  update({ step: 'review', clientUuid: createUuid() });
  await offlineStore.remove(props.date, previous).catch(() => undefined);
}

async function keepMine(server: Reading | null): Promise<void> {
  // Ein neuer Vorgang auf Grundlage des Serverstands; der alte bleibt beantwortet.
  update({ version: server?.version ?? null, clientUuid: createUuid() });
  await save(false);
}

async function keepServer(): Promise<void> {
  await offlineStore.remove(props.date, draft.value.clientUuid).catch(() => undefined);
  clearDraft(props.date);
  await (fromHistory ? goBack(router, exitTo) : router.push(exitTo));
}

function shift(minutes: number): void {
  const time = draft.value.readingTime;
  if (typeof time === 'string') {
    update({ readingTime: shiftTime(time, minutes) });
  }
}

function serverValue(server: Reading | null, field: Field): number | null {
  return server === null ? null : server[`${field}_tenths`];
}

function recordLine(comparison: Comparison): string | null {
  const record = comparison.records[0];
  if (record === undefined) {
    return null;
  }
  const fieldKey: Record<string, TextKey> = {
    current: 'captureRecordFieldCurrent',
    min: 'captureRecordFieldMin',
    max: 'captureRecordFieldMax',
  };
  return t(record.kind === 'warm' ? 'captureRecordWarm' : 'captureRecordCold', {
    field: t(fieldKey[record.field] ?? 'captureRecordFieldCurrent'),
    date: formatDayMonth(props.date),
    since: String(record.since),
  });
}

function meanText(comparison: Comparison): string | null {
  const mean = comparison.reference_mean;
  if (mean.mean_tenths === null) {
    return null;
  }
  return t('captureReferenceMean', {
    start: String(mean.start_year),
    end: String(mean.end_year),
    value: formatTenths(roundTenths(mean.mean_tenths)),
  });
}
</script>

<template>
  <div class="page capture">
    <header class="capture-header">
      <RouterLink v-slot="{ href, navigate }" :to="exitTo" custom>
        <a :href="href" class="button button--small" @click="leave($event, navigate)">{{
          t('back')
        }}</a>
      </RouterLink>
      <p class="capture-date">{{ formatWeekdayDayMonth(date) }}</p>
    </header>

    <p v-if="isFuture" class="notice" role="alert">{{ t('captureFuture') }}</p>

    <p v-else-if="screen.kind === 'loading'" role="status">{{ t('captureLoading') }}</p>

    <template v-else-if="screen.kind === 'step'">
      <section v-if="draft.step === 'time'" class="stack" data-test="moment">
        <h1 class="capture-title">{{ t('captureTimeQuestion') }}</h1>
        <p>
          {{
            t('captureTimeHint', {
              start: formatDayMonth(window.start),
              end: formatDayMonth(latestReadDay),
            })
          }}
        </p>
        <label class="field">
          <span class="field-label">{{ t('captureDateLabel') }}</span>
          <input
            v-model="dateInput"
            class="text-input time-input"
            type="date"
            :min="window.start"
            :max="latestReadDay"
          />
        </label>
        <label class="field">
          <span class="field-label">{{ t('captureTimeLabel') }}</span>
          <input v-model="timeInput" class="text-input time-input" type="time" />
        </label>
        <div class="actions">
          <button type="button" class="button button--secondary" @click="submitMoment(false)">
            {{ t('captureTimeUnknown') }}
          </button>
          <button
            type="button"
            class="button button--primary"
            :disabled="!momentValid"
            @click="submitMoment(true)"
          >
            {{ t('captureNext') }}
          </button>
        </div>
      </section>

      <ValueEntry
        v-else-if="draft.step === 'current' || draft.step === 'min' || draft.step === 'max'"
        :key="draft.step"
        :title="t(STEP_TITLES[draft.step])"
        :hint="draft.step === 'current' ? undefined : since"
        :field="draft.step"
        :initial="draft[draft.step]"
        :initial-text="typingText(draft.step)"
        :allow-missing="allowMissing(draft.step)"
        @input="(text) => typed(draft.step as Field, text)"
        @submit="(value) => submitValue(draft.step as Field, value)"
      />

      <section v-else class="stack" data-test="review">
        <h1 class="capture-title">{{ t('captureReviewTitle') }}</h1>
        <p v-if="rejected" class="notice" role="alert" data-test="rejected">
          {{ t('captureRejected') }}
        </p>
        <p>{{ t('captureReviewHint') }}</p>
        <button
          v-for="field in FIELDS"
          :key="field"
          type="button"
          class="review-row"
          :data-test="`review-${field}`"
          @click="goTo(field)"
        >
          <span>{{ t(STEP_TITLES[field]) }}</span>
          <span class="review-value" :class="`review-value--${field}`">
            {{ values[field] === null ? t('captureValueMissing') : formatTenths(values[field]) }}
          </span>
        </button>
        <div class="review-time card">
          <button type="button" class="review-row review-row--plain" @click="goTo('time')">
            <span>{{ t('captureReadAtLabel') }}</span>
            <span class="review-time-value" data-test="review-time">
              {{
                draft.readOn && draft.readingTime
                  ? t('captureReadAt', {
                      date: formatWeekdayDayMonth(draft.readOn),
                      time: draft.readingTime,
                    })
                  : t('captureTimeMissing')
              }}
            </span>
          </button>
          <div v-if="draft.readOn && draft.readingTime" class="actions">
            <button type="button" class="button button--small" @click="shift(-5)">
              {{ t('captureTimeEarlier') }}
            </button>
            <button type="button" class="button button--small" @click="shift(5)">
              {{ t('captureTimeLater') }}
            </button>
          </div>
        </div>
        <button
          type="button"
          class="button button--primary"
          :disabled="saving"
          @click="save(false)"
        >
          {{ saving ? t('captureSaving') : t('captureSave') }}
        </button>
      </section>
    </template>

    <section v-else-if="screen.kind === 'confirm'" class="stack" data-test="confirm">
      <h1 class="capture-title">{{ t('captureConfirmTitle') }}</h1>
      <p
        v-for="warning in screen.warnings"
        :key="`${warning.code}-${warning.field}`"
        class="card warning-text"
      >
        {{ warningText(warning, values, date) }}
      </p>
      <div class="actions">
        <button type="button" class="button button--secondary" @click="change">
          {{ t('captureChange') }}
        </button>
        <button type="button" class="button button--primary" :disabled="saving" @click="save(true)">
          {{ t('captureConfirm') }}
        </button>
      </div>
    </section>

    <section v-else-if="screen.kind === 'conflict'" class="stack" data-test="conflict">
      <h1 class="capture-title">{{ t('captureConflictTitle') }}</h1>
      <p>{{ t('captureConflictText') }}</p>
      <div class="conflict-columns">
        <div class="card">
          <h2 class="section-title">{{ t('captureConflictMine') }}</h2>
          <p v-for="field in FIELDS" :key="field">
            {{ t(STEP_TITLES[field]) }}: {{ formatTenths(values[field]) }}
          </p>
        </div>
        <div class="card">
          <h2 class="section-title">{{ t('captureConflictServer') }}</h2>
          <p v-for="field in FIELDS" :key="field">
            {{ t(STEP_TITLES[field]) }}: {{ formatTenths(serverValue(screen.server, field)) }}
          </p>
        </div>
      </div>
      <button
        type="button"
        class="button button--primary"
        :disabled="saving"
        @click="keepMine(screen.server)"
      >
        {{ t('captureKeepMine') }}
      </button>
      <button type="button" class="button button--secondary" @click="keepServer">
        {{ t('captureKeepServer') }}
      </button>
    </section>

    <section v-else-if="screen.kind === 'queued'" class="stack" data-test="queued">
      <h1 class="capture-title" role="status">{{ t('captureQueuedTitle') }}</h1>
      <p>{{ t('captureQueuedHint') }}</p>
      <p v-if="!fromHistory" class="notice">{{ t('captureResetThermometer') }}</p>
      <RouterLink v-slot="{ href, navigate }" :to="exitTo" custom>
        <a :href="href" class="button button--primary" @click="leave($event, navigate)">{{
          t('captureDone')
        }}</a>
      </RouterLink>
      <button type="button" class="button button--secondary" @click="change">
        {{ t('captureQueuedChange') }}
      </button>
    </section>

    <section v-else-if="screen.kind === 'saved'" class="stack" data-test="saved">
      <h1 class="saved-title" role="status">{{ t('captureSavedTitle') }}</h1>
      <p v-if="!fromHistory" class="notice">{{ t('captureResetThermometer') }}</p>
      <div class="card stack">
        <p v-if="screen.comparison.previous_year.current_tenths !== null">
          {{
            t('capturePreviousYear', {
              value: formatTenths(screen.comparison.previous_year.current_tenths),
            })
          }}
        </p>
        <p v-if="meanText(screen.comparison)">{{ meanText(screen.comparison) }}</p>
        <p v-if="recordLine(screen.comparison)">{{ recordLine(screen.comparison) }}</p>
      </div>
      <RouterLink v-slot="{ href, navigate }" :to="exitTo" custom>
        <a :href="href" class="button button--primary" @click="leave($event, navigate)">{{
          t('captureDone')
        }}</a>
      </RouterLink>
    </section>

    <section v-else class="stack">
      <p class="notice" role="alert">{{ t('connectionFailed') }}</p>
      <button type="button" class="button button--primary" @click="save(confirmed)">
        {{ t('captureRetry') }}
      </button>
    </section>
  </div>
</template>

<style scoped>
.capture-header {
  display: flex;
  align-items: center;
  gap: var(--space-16);
}

.capture-date {
  font-size: 1.375rem;
  font-weight: 700;
}

.capture-title {
  margin: 0;
  font-size: 2rem;
  font-weight: 700;
  line-height: 1.2;
}

.saved-title {
  margin: 0;
  font-size: 2.75rem;
  font-weight: 700;
  line-height: 1.1;
}

.time-input {
  font-size: 2rem;
}

.actions {
  display: flex;
  gap: var(--space-12);
}

.actions .button {
  flex: 1;
}

.review-row {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  gap: var(--space-16);
  width: 100%;
  min-height: 4rem;
  padding: var(--space-12) var(--space-16);
  border: 0;
  border-radius: var(--radius-large);
  background: var(--color-surface);
  color: var(--color-text);
  font: inherit;
  text-align: left;
  cursor: pointer;
}

.review-row--plain {
  padding: 0;
}

.review-value {
  font-size: 2.5rem;
  font-weight: 700;
  line-height: 1.1;
  font-variant-numeric: tabular-nums;
  color: var(--color-primary);
}

.review-value--min {
  color: var(--color-min);
}

.review-value--max {
  color: var(--color-max);
}

.review-time {
  display: flex;
  flex-direction: column;
  gap: var(--space-12);
}

.review-time-value {
  font-weight: 700;
}

.warning-text {
  font-size: 1.375rem;
}

.conflict-columns {
  display: grid;
  gap: var(--space-12);
}
</style>
