<script setup lang="ts">
import ConnectionFailed from '../components/ConnectionFailed.vue';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../api/client';
import { fetchPeriodComparison, type PeriodComparison } from '../api/comparison';
import type { ReadingField } from '../api/history';
import type { ReferencePeriod } from '../api/statistics';
import { compareChartOption } from '../charts/compare-chart';
import ExportBar from '../components/ExportBar.vue';
import ChartView from '../components/ChartView.vue';
import FieldChoice from '../components/FieldChoice.vue';
import PageHeader from '../components/PageHeader.vue';
import { FIELD_KEYS } from '../fields';
import {
  formatMeanDegrees,
  formatMonthName,
  formatMonthShort,
  formatSignedDegrees,
} from '../format';
import { t } from '../i18n';
import { berlinClock } from '../target-time';

/** Zeiträume vergleichen, A5 (SPEC 7.3): zwei frei wählbare Spannen, Differenz B − A. */
const FIRST_YEAR = 1979;
const DEFAULT_LENGTH = 10;

const route = useRoute();
const router = useRouter();
const thisYear = Number(berlinClock(new Date()).date.slice(0, 4));
const lastYear = thisYear - 1;
const allYears = Array.from(
  { length: thisYear - FIRST_YEAR + 1 },
  (_, index) => FIRST_YEAR + index,
);
const monthLabels = Array.from({ length: 12 }, (_, index) => formatMonthShort(index + 1));

const comparison = ref<PeriodComparison | null>(null);
const failed = ref(false);
const field = ref<ReadingField>('current');
const point = ref<number | null>(null);

/** Standard: die ersten zehn Jahre gegen die letzten zehn abgeschlossenen. */
const DEFAULTS: { a: ReferencePeriod; b: ReferencePeriod } = {
  a: { start_year: FIRST_YEAR, end_year: FIRST_YEAR + DEFAULT_LENGTH - 1 },
  b: { start_year: lastYear - DEFAULT_LENGTH + 1, end_year: lastYear },
};

function parse(value: unknown, fallback: ReferencePeriod): ReferencePeriod {
  const match = typeof value === 'string' ? /^(\d{4})-(\d{4})$/.exec(value) : null;
  if (match === null) {
    return fallback;
  }
  const [start, end] = [Number(match[1]), Number(match[2])];
  return start >= FIRST_YEAR && start <= end && end <= thisYear
    ? { start_year: start, end_year: end }
    : fallback;
}

const a = computed(() => parse(route.query.a, DEFAULTS.a));
const b = computed(() => parse(route.query.b, DEFAULTS.b));

function span(period: ReferencePeriod): string {
  return `${period.start_year}–${period.end_year}`;
}

/** Ändert Beginn oder Ende einer Spanne; das andere Ende rückt mit, wenn nötig. */
function change(which: 'a' | 'b', end: 'start' | 'end', year: number): void {
  const current = which === 'a' ? a.value : b.value;
  const next =
    end === 'start'
      ? { start_year: year, end_year: Math.max(year, current.end_year) }
      : { start_year: Math.min(year, current.start_year), end_year: year };
  const periods = { a: a.value, b: b.value, [which]: next };
  void router.replace({
    query: {
      a: `${periods.a.start_year}-${periods.a.end_year}`,
      b: `${periods.b.start_year}-${periods.b.end_year}`,
    },
  });
}

const data = computed(() => comparison.value?.[field.value] ?? null);

const rows = computed(() => {
  const value = data.value;
  if (value === null) {
    return [];
  }
  return [
    ...value.months.map((month) => ({
      key: String(month.month),
      label: formatMonthName(month.month),
      pair: month,
    })),
    { key: 'year', label: t('compareYearRow'), pair: value.year },
  ];
});

const chartOption = computed(() =>
  data.value === null
    ? null
    : compareChartOption({
        field: field.value,
        monthLabels,
        series: [
          { name: span(b.value), values: data.value.months.map((month) => month.b.mean_tenths) },
          { name: span(a.value), values: data.value.months.map((month) => month.a.mean_tenths) },
        ],
      }),
);

const pointLine = computed(() => {
  const month = point.value === null ? undefined : data.value?.months[point.value];
  if (month === undefined) {
    return t('chartPointHint');
  }
  return t('comparePeriodsPointLine', {
    month: formatMonthName(month.month),
    a: span(a.value),
    aMean: formatMeanDegrees(month.a.mean_tenths),
    b: span(b.value),
    bMean: formatMeanDegrees(month.b.mean_tenths),
    difference: formatSignedDegrees(month.difference_mean_tenths),
  });
});

async function load(): Promise<void> {
  failed.value = false;
  point.value = null;
  try {
    comparison.value = await fetchPeriodComparison(api, a.value, b.value);
  } catch {
    failed.value = true;
  }
}

watch(
  () => `${span(a.value)}|${span(b.value)}`,
  () => void load(),
  { immediate: true },
);
</script>

<template>
  <div class="page page--wide stats">
    <PageHeader :title="t('comparePeriodsTitle')" back-to="/analysis/more" follow-history />

    <div class="periods">
      <fieldset
        v-for="which in ['a', 'b'] as const"
        :key="which"
        class="period"
        :data-test="`period-${which}`"
      >
        <legend class="field-label">
          {{ which === 'a' ? t('comparePeriodA') : t('comparePeriodB') }}
        </legend>
        <label class="field">
          <span class="field-label">{{ t('analysisSettingsFrom') }}</span>
          <select
            class="select"
            :value="(which === 'a' ? a : b).start_year"
            :data-test="`${which}-start`"
            @change="change(which, 'start', Number(($event.target as HTMLSelectElement).value))"
          >
            <option v-for="year in allYears" :key="year" :value="year">{{ year }}</option>
          </select>
        </label>
        <label class="field">
          <span class="field-label">{{ t('analysisSettingsTo') }}</span>
          <select
            class="select"
            :value="(which === 'a' ? a : b).end_year"
            :data-test="`${which}-end`"
            @change="change(which, 'end', Number(($event.target as HTMLSelectElement).value))"
          >
            <option v-for="year in allYears" :key="year" :value="year">{{ year }}</option>
          </select>
        </label>
      </fieldset>
    </div>
    <FieldChoice v-model="field" />

    <ConnectionFailed v-if="failed" />

    <div v-if="comparison && data" class="stats-grid compare-grid">
      <div class="stack stats-side">
        <section class="card stack">
          <h2 class="section-title">{{ t('compareTableTitle') }}</h2>
          <p data-test="spans">{{ t('comparePeriodsSpans', { a: span(a), b: span(b) }) }}</p>
          <div class="table-scroll">
            <table class="data-table" data-test="table">
              <thead>
                <tr>
                  <th scope="col">{{ t('yearMonthColumn') }}</th>
                  <th scope="col">{{ t('comparePeriodMean', { which: 'A' }) }}</th>
                  <th scope="col">{{ t('comparePeriodMean', { which: 'B' }) }}</th>
                  <th scope="col">{{ t('comparePeriodDifference') }}</th>
                  <th scope="col" class="wide-only">
                    {{ t('comparePeriodMedian', { which: 'A' }) }}
                  </th>
                  <th scope="col" class="wide-only">
                    {{ t('comparePeriodMedian', { which: 'B' }) }}
                  </th>
                  <th scope="col" class="wide-only">
                    {{ t('comparePeriodSpread', { which: 'A' }) }}
                  </th>
                  <th scope="col" class="wide-only">
                    {{ t('comparePeriodSpread', { which: 'B' }) }}
                  </th>
                  <th scope="col" class="wide-only">{{ t('comparePeriodCount') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in rows" :key="row.key" :class="{ 'sum-row': row.key === 'year' }">
                  <th scope="row">{{ row.label }}</th>
                  <td>{{ formatMeanDegrees(row.pair.a.mean_tenths) }}</td>
                  <td>{{ formatMeanDegrees(row.pair.b.mean_tenths) }}</td>
                  <td>{{ formatSignedDegrees(row.pair.difference_mean_tenths) }}</td>
                  <td class="wide-only">{{ formatMeanDegrees(row.pair.a.median_tenths) }}</td>
                  <td class="wide-only">{{ formatMeanDegrees(row.pair.b.median_tenths) }}</td>
                  <td class="wide-only">
                    {{ formatMeanDegrees(row.pair.a.standard_deviation_tenths) }}
                  </td>
                  <td class="wide-only">
                    {{ formatMeanDegrees(row.pair.b.standard_deviation_tenths) }}
                  </td>
                  <td class="wide-only">{{ row.pair.a.n }} / {{ row.pair.b.n }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <p class="unit-note">{{ t('unitNote') }}</p>
          <p>{{ t('comparePeriodsHint') }}</p>
        </section>
      </div>

      <div class="stack stats-course">
        <section class="card stack">
          <h2 class="section-title">{{ t('compareChartTitle') }}</h2>
          <ChartView
            v-if="chartOption"
            downloadable
            :option="chartOption"
            :label="
              t('comparePeriodsChartLabel', { field: t(FIELD_KEYS[field]), a: span(a), b: span(b) })
            "
            @point="point = $event"
          />
          <p class="chart-point" aria-live="polite" data-test="point">{{ pointLine }}</p>
        </section>
      </div>
    </div>
    <ExportBar />
  </div>
</template>

<style scoped>
.periods {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-16);
}

.period {
  display: flex;
  gap: var(--space-12);
  margin: 0;
  padding: var(--space-12) var(--space-16);
  border: 2px solid var(--color-line);
  border-radius: 12px;
}

.data-table .sum-row > * {
  font-weight: 700;
  border-top: 2px solid var(--color-line);
}
</style>
