<script setup lang="ts">
import ConnectionFailed from '../components/ConnectionFailed.vue';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../api/client';
import { fetchYearComparison, type YearCell, type YearComparison } from '../api/comparison';
import type { ReadingField } from '../api/history';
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
import { useWideScreen } from '../wide-screen';

/** Jahre vergleichen, A4 (SPEC 7.3): am Desktop bis zu 5 Jahre, am Handy 2. */
const FIRST_YEAR = 1979;
const DESKTOP_MAX = 5;
const PHONE_MAX = 2;

const route = useRoute();
const router = useRouter();
const wide = useWideScreen();
const thisYear = Number(berlinClock(new Date()).date.slice(0, 4));
const allYears = Array.from({ length: thisYear - FIRST_YEAR + 1 }, (_, index) => thisYear - index);
const monthLabels = Array.from({ length: 12 }, (_, index) => formatMonthShort(index + 1));

const comparison = ref<YearComparison | null>(null);
const failed = ref(false);
const field = ref<ReadingField>('current');
const point = ref<number | null>(null);

const maxYears = computed(() => (wide.value ? DESKTOP_MAX : PHONE_MAX));

/** Jahre aus der Adresse; Ungültiges fällt auf dieses und das vorige Jahr zurück. */
const years = computed(() => {
  const raw = typeof route.query.years === 'string' ? route.query.years.split(',') : [];
  const parsed = [...new Set(raw.map(Number))].filter(
    (year) => Number.isInteger(year) && year >= FIRST_YEAR && year <= thisYear,
  );
  const chosen = parsed.slice(0, maxYears.value);
  return chosen.length >= 2 ? chosen : [thisYear, thisYear - 1];
});

function show(next: number[]): void {
  void router.replace({ query: { years: next.join(',') } });
}

/** Ein schon gewähltes Jahr tauscht den Platz, statt doppelt zu stehen. */
function change(index: number, year: number): void {
  const next = [...years.value];
  const other = next.indexOf(year);
  if (other >= 0) {
    next[other] = next[index] ?? year;
  }
  next[index] = year;
  show(next);
}

function remove(index: number): void {
  show(years.value.filter((_, position) => position !== index));
}

function add(): void {
  const free = allYears.find((year) => !years.value.includes(year));
  if (free !== undefined) {
    show([...years.value, free]);
  }
}

const data = computed(() => comparison.value?.[field.value] ?? null);
const base = computed(() => years.value[0] ?? thisYear);
const others = computed(() => years.value.slice(1));

function meanCell(cell: YearCell | undefined): string {
  return formatMeanDegrees(cell?.mean_tenths ?? null);
}

function counts(cell: YearCell | undefined): boolean {
  return cell !== undefined && cell.reliable && !cell.running;
}

const rows = computed(() => {
  const value = data.value;
  if (value === null) {
    return [];
  }
  const monthRows = value.months.map((month) => ({
    key: String(month.month),
    label: formatMonthName(month.month),
    cells: month.years,
  }));
  return [...monthRows, { key: 'year', label: t('compareYearRow'), cells: value.year }];
});

const chartOption = computed(() =>
  data.value === null
    ? null
    : compareChartOption({
        field: field.value,
        monthLabels,
        series: years.value.map((year, index) => ({
          name: String(year),
          values: data.value?.months.map((month) => month.years[index]?.mean_tenths ?? null) ?? [],
        })),
      }),
);

const pointLine = computed(() => {
  const month = point.value === null ? undefined : data.value?.months[point.value];
  if (month === undefined) {
    return t('chartPointHint');
  }
  const values = month.years
    .map((cell) => `${cell.year} ${formatMeanDegrees(cell.mean_tenths)} °C`)
    .join(', ');
  return `${formatMonthName(month.month)}: ${values}`;
});

async function load(): Promise<void> {
  failed.value = false;
  point.value = null;
  try {
    comparison.value = await fetchYearComparison(api, years.value);
  } catch {
    failed.value = true;
  }
}

watch(
  () => years.value.join(','),
  () => void load(),
  { immediate: true },
);
</script>

<template>
  <div class="page page--wide stats">
    <PageHeader :title="t('compareYearsTitle')" back-to="/analysis/more" follow-history />

    <div class="year-choice" data-test="year-choice">
      <div v-for="(year, index) in years" :key="index" class="year-pick">
        <label class="field">
          <span class="field-label">{{
            index === 0 ? t('compareBaseYear') : t('compareOtherYear', { n: String(index + 1) })
          }}</span>
          <select
            class="select"
            :value="year"
            :data-test="`year-${index}`"
            @change="change(index, Number(($event.target as HTMLSelectElement).value))"
          >
            <option v-for="option in allYears" :key="option" :value="option">{{ option }}</option>
          </select>
        </label>
        <button
          v-if="years.length > 2"
          type="button"
          class="button button--small"
          :data-test="`remove-${index}`"
          @click="remove(index)"
        >
          {{ t('compareRemove') }}
        </button>
      </div>
      <button
        v-if="years.length < maxYears"
        type="button"
        class="button button--small add"
        data-test="add"
        @click="add"
      >
        {{ t('compareAdd') }}
      </button>
    </div>
    <FieldChoice v-model="field" />

    <ConnectionFailed v-if="failed" />

    <div v-if="comparison && data" class="stats-grid compare-grid">
      <div class="stack stats-side">
        <section class="card stack">
          <h2 class="section-title">{{ t('compareTableTitle') }}</h2>
          <div class="table-scroll">
            <table class="data-table" data-test="table">
              <thead>
                <tr>
                  <th scope="col">{{ t('yearMonthColumn') }}</th>
                  <th v-for="year in years" :key="year" scope="col">{{ year }}</th>
                  <th v-for="year in others" :key="`d${year}`" scope="col">
                    {{ t('compareDifferenceColumn', { year: String(year), base: String(base) }) }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in rows" :key="row.key" :class="{ 'sum-row': row.key === 'year' }">
                  <th scope="row">{{ row.label }}</th>
                  <td
                    v-for="(cell, index) in row.cells"
                    :key="index"
                    :class="{ unreliable: !counts(cell) }"
                  >
                    {{ meanCell(cell) }}
                  </td>
                  <td v-for="(cell, index) in row.cells.slice(1)" :key="`d${index}`">
                    {{ formatSignedDegrees(cell.difference_tenths) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <p class="unit-note">{{ t('unitNote') }}</p>
          <p>{{ t('compareYearsHint', { base: String(base) }) }}</p>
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
              t('compareYearsChartLabel', { field: t(FIELD_KEYS[field]), years: years.join(', ') })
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
.year-choice {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-12);
  align-items: flex-end;
}

.year-pick {
  display: flex;
  gap: var(--space-8);
  align-items: flex-end;
}

.data-table .sum-row > * {
  font-weight: 700;
  border-top: 2px solid var(--color-line);
}
</style>
