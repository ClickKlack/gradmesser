<script setup lang="ts">
import { failureKey, hiddenWhileUpdating } from '../updating';
import { computed, onMounted, ref, watch } from 'vue';
import { ApiError, api } from '../api/client';
import { fetchSettings, saveAnalysis, type AnalysisSettings } from '../api/settings';
import { t } from '../i18n';
import type { TextKey } from '../locales/de';

/**
 * Referenzzeitraum für „üblich“ und Schwellwert für vollständige Jahre (SPEC 7.1).
 * Gilt auf allen Geräten; Ableser und Admin dürfen ändern.
 */
const FIRST_YEAR = 1979;
/** Wie im Backend: kürzere Zeiträume schwanken zu stark. */
const MIN_YEARS = 10;
const SLOTS_PER_YEAR = 72;
const DEFAULT = { start: 1996, end: 2025, threshold: 58 };
/** Gängige Anteile von 72 Stichtagen: 50, 60, 70, 75, 80, 90 und 100 %. */
const THRESHOLDS = [36, 43, 50, 54, 58, 65, 72];

const current = ref<AnalysisSettings | null>(null);
const editing = ref(false);
const start = ref(DEFAULT.start);
const end = ref(DEFAULT.end);
const threshold = ref(DEFAULT.threshold);
const busy = ref(false);
const message = ref<{ key: TextKey; alert: boolean } | null>(null);

const lastYear = computed(() => current.value?.last_year ?? DEFAULT.end);
const startYears = computed(() => range(FIRST_YEAR, lastYear.value - MIN_YEARS + 1));
const endYears = computed(() => range(start.value + MIN_YEARS - 1, lastYear.value));
const thresholds = computed(() =>
  [...new Set([...THRESHOLDS, threshold.value])].sort((a, b) => a - b),
);
const isDefault = computed(
  () =>
    start.value === DEFAULT.start &&
    end.value === DEFAULT.end &&
    threshold.value === DEFAULT.threshold,
);

function range(from: number, to: number): number[] {
  return Array.from({ length: Math.max(0, to - from + 1) }, (_, index) => from + index);
}

function percent(value: number): string {
  return String(Math.round((value / SLOTS_PER_YEAR) * 100));
}

// Ein früherer Beginn darf das Ende nicht unter die Mindestlänge drücken.
watch(start, (value) => {
  if (end.value < value + MIN_YEARS - 1) {
    end.value = Math.min(value + MIN_YEARS - 1, lastYear.value);
  }
});

onMounted(async () => {
  try {
    current.value = (await fetchSettings(api)).analysis;
  } catch {
    message.value = { key: 'connectionFailed', alert: true };
  }
});

function edit(settings: AnalysisSettings): void {
  start.value = settings.reference_period.start_year;
  end.value = settings.reference_period.end_year;
  threshold.value = settings.year_threshold;
  editing.value = true;
  message.value = null;
}

function restoreDefault(): void {
  start.value = DEFAULT.start;
  end.value = DEFAULT.end;
  threshold.value = DEFAULT.threshold;
}

async function save(): Promise<void> {
  busy.value = true;
  message.value = null;
  try {
    current.value = (
      await saveAnalysis(api, {
        reference_period: { start_year: start.value, end_year: end.value },
        year_threshold: threshold.value,
      })
    ).analysis;
    editing.value = false;
    message.value = { key: 'analysisSettingsSaved', alert: false };
  } catch (error) {
    const invalid =
      error instanceof ApiError &&
      (error.code === 'reference_period_invalid' || error.code === 'year_threshold_invalid');
    message.value = { key: invalid ? 'analysisSettingsInvalid' : failureKey(error), alert: true };
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <section class="card stack" data-test="analysis-settings">
    <h2 class="section-title">{{ t('analysisSettingsTitle') }}</h2>
    <template v-if="current && !editing">
      <p data-test="analysis-period">
        {{
          t('analysisSettingsPeriod', {
            start: String(current.reference_period.start_year),
            end: String(current.reference_period.end_year),
          })
        }}
      </p>
      <p data-test="analysis-threshold">
        {{
          t('analysisSettingsThreshold', {
            n: String(current.year_threshold),
            percent: percent(current.year_threshold),
          })
        }}
      </p>
      <button
        type="button"
        class="button button--small"
        data-test="analysis-edit"
        @click="edit(current)"
      >
        {{ t('analysisSettingsChange') }}
      </button>
    </template>
    <form v-if="editing" class="stack" @submit.prevent="save">
      <div class="period">
        <label class="field">
          <span class="field-label">{{ t('analysisSettingsFrom') }}</span>
          <select v-model.number="start" class="select" data-test="analysis-start">
            <option v-for="year in startYears" :key="year" :value="year">{{ year }}</option>
          </select>
        </label>
        <label class="field">
          <span class="field-label">{{ t('analysisSettingsTo') }}</span>
          <select v-model.number="end" class="select" data-test="analysis-end">
            <option v-for="year in endYears" :key="year" :value="year">{{ year }}</option>
          </select>
        </label>
      </div>
      <label class="field">
        <span class="field-label">{{ t('analysisSettingsThresholdLabel') }}</span>
        <select v-model.number="threshold" class="select" data-test="analysis-threshold-choice">
          <option v-for="value in thresholds" :key="value" :value="value">
            {{
              t('analysisSettingsThresholdOption', { n: String(value), percent: percent(value) })
            }}
          </option>
        </select>
      </label>
      <p>{{ t('analysisSettingsHint') }}</p>
      <button
        v-if="!isDefault"
        type="button"
        class="button button--small"
        data-test="analysis-default"
        @click="restoreDefault"
      >
        {{ t('analysisSettingsDefault') }}
      </button>
      <div class="actions">
        <button type="button" class="button button--secondary" @click="editing = false">
          {{ t('targetTimeCancel') }}
        </button>
        <button type="submit" class="button button--primary" :disabled="busy">
          {{ t('targetTimeSave') }}
        </button>
      </div>
    </form>
    <p
      v-if="message && !hiddenWhileUpdating(message.key)"
      :class="{ notice: message.alert }"
      :role="message.alert ? 'alert' : 'status'"
    >
      {{ t(message.key) }}
    </p>
  </section>
</template>

<style scoped>
.period,
.actions {
  display: flex;
  gap: var(--space-12);
}

.period .field,
.actions .button {
  flex: 1;
}
</style>
