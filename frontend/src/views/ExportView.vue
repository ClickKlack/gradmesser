<script setup lang="ts">
import { computed, ref } from 'vue';
import type { DownloadedFile } from '../api/client';
import { downloadCsv, downloadList, type ExportFilter } from '../api/export';
import { READING_FIELDS, type ReadingField } from '../api/history';
import NavIcon from '../components/NavIcon.vue';
import PageHeader from '../components/PageHeader.vue';
import { deliverFile } from '../export/file-delivery';
import { FIELD_KEYS } from '../fields';
import { t } from '../i18n';
import { FIRST_REPORT_YEAR } from '../report-month';
import { berlinClock } from '../target-time';

/**
 * Datenexport (SPEC 8): CSV und die gewohnte Excel-Liste, gefiltert nach Jahren
 * und Messgrößen.
 */
const currentYear = Number(berlinClock(new Date()).date.slice(0, 4));
const years = Array.from(
  { length: currentYear - FIRST_REPORT_YEAR + 1 },
  (_, index) => currentYear - index,
);
const from = ref(FIRST_REPORT_YEAR);
const to = ref(currentYear);
const fields = ref<ReadingField[]>([...READING_FIELDS]);
const state = ref<'working' | 'failed' | null>(null);

const noField = computed(() => fields.value.length === 0);
/** Liegt „Von“ hinter „Bis“, gelten die Jahre einfach andersherum. */
const filter = computed<ExportFilter>(() => ({
  from: Math.min(from.value, to.value),
  to: Math.max(from.value, to.value),
  fields: READING_FIELDS.filter((field) => fields.value.includes(field)),
}));

function toggle(field: ReadingField): void {
  fields.value = fields.value.includes(field)
    ? fields.value.filter((chosen) => chosen !== field)
    : [...fields.value, field];
}

async function run(download: (filter: ExportFilter) => Promise<DownloadedFile>): Promise<void> {
  state.value = 'working';
  try {
    await deliverFile(await download(filter.value));
    state.value = null;
  } catch {
    state.value = 'failed';
  }
}
</script>

<template>
  <div class="page export">
    <PageHeader :title="t('exportTitle')" back-to="/analysis" follow-history />
    <p>{{ t('exportIntro') }}</p>
    <section class="card stack">
      <fieldset class="years">
        <legend class="field-label">{{ t('exportYears') }}</legend>
        <label class="field">
          {{ t('exportFrom') }}
          <select v-model.number="from" class="select" data-test="from">
            <option v-for="year in years" :key="year" :value="year">{{ year }}</option>
          </select>
        </label>
        <label class="field">
          {{ t('exportTo') }}
          <select v-model.number="to" class="select" data-test="to">
            <option v-for="year in years" :key="year" :value="year">{{ year }}</option>
          </select>
        </label>
      </fieldset>
      <fieldset class="fields">
        <legend class="field-label">{{ t('exportFields') }}</legend>
        <label v-for="field in READING_FIELDS" :key="field" class="check-row">
          <input
            type="checkbox"
            :checked="fields.includes(field)"
            :data-test="`field-${field}`"
            @change="toggle(field)"
          />
          {{ t(FIELD_KEYS[field]) }}
        </label>
      </fieldset>
      <p v-if="noField" class="notice" role="status" data-test="no-field">
        {{ t('exportNoField') }}
      </p>
    </section>
    <section class="stack">
      <div class="choice">
        <button
          type="button"
          class="button button--secondary"
          data-test="csv"
          :disabled="noField || state === 'working'"
          @click="run(downloadCsv)"
        >
          <NavIcon name="export" />
          {{ t('exportCsv') }}
        </button>
        <p>{{ t('exportCsvHint') }}</p>
      </div>
      <div class="choice">
        <button
          type="button"
          class="button button--secondary"
          data-test="list"
          :disabled="noField || state === 'working'"
          @click="run(downloadList)"
        >
          <NavIcon name="excel" />
          {{ t('exportList') }}
        </button>
        <p>{{ t('exportListHint') }}</p>
      </div>
      <p v-if="state" role="status" data-test="state">
        {{ state === 'working' ? t('exportWorking') : t('exportFailed') }}
      </p>
    </section>
  </div>
</template>

<style scoped>
fieldset {
  margin: 0;
  padding: 0;
  border: 0;
}

.years {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-16);
}

.years legend,
.fields legend {
  margin-bottom: var(--space-8);
}

.choice {
  display: flex;
  flex-direction: column;
  gap: var(--space-8);
}

.choice p {
  margin: 0;
}
</style>
