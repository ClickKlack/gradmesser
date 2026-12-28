<script setup lang="ts">
import ConnectionFailed from '../components/ConnectionFailed.vue';
import { computed, ref, watch } from 'vue';
import { api } from '../api/client';
import { READING_FIELDS, type ReadingField } from '../api/history';
import { fetchYearStatistics, type YearField, type YearStatistics } from '../api/statistics';
import { yearChartOption } from '../charts/year-chart';
import ExportBar from '../components/ExportBar.vue';
import ChartView from '../components/ChartView.vue';
import FieldChoice from '../components/FieldChoice.vue';
import PageHeader from '../components/PageHeader.vue';
import StationToggle from '../components/StationToggle.vue';
import { FIELD_KEYS } from '../fields';
import {
  formatDayMonth,
  formatDayMonthShort,
  formatDegrees,
  formatMeanDegrees,
  formatMonthShort,
  formatSignedDegrees,
  formatTenths,
} from '../format';
import { t } from '../i18n';
import { showStation, stationLabel } from '../station-view';
import { berlinClock } from '../target-time';

/** Jahr aus der Adresse, vierstellig. */
const props = defineProps<{ year: string }>();

const FIRST_YEAR = 1979;
const thisYear = Number(berlinClock(new Date()).date.slice(0, 4));

const statistics = ref<YearStatistics | null>(null);
const failed = ref(false);
const field = ref<ReadingField>('current');
const point = ref<number | null>(null);

const yearNumber = computed(() => Number(props.year));
const period = computed(() => {
  const span = statistics.value?.reference_period;
  return span === undefined
    ? { start: '', end: '' }
    : { start: String(span.start_year), end: String(span.end_year) };
});
const monthLabels = Array.from({ length: 12 }, (_, index) => formatMonthShort(index + 1));

interface Cell {
  value: string;
  detail?: string;
}

function extreme(tenths: number | null, dates: string[]): Cell {
  return { value: formatDegrees(tenths), detail: dates.map(formatDayMonthShort).join(', ') };
}

const statRows = computed(() => {
  const summary = statistics.value?.summary;
  if (summary === undefined) {
    return [];
  }
  const row = (label: string, cell: (value: YearField) => Cell | string) => ({
    label,
    cells: READING_FIELDS.map((name) => {
      const content = cell(summary[name]);
      return typeof content === 'string' ? { value: content } : content;
    }),
  });
  return [
    row(t('statsMean'), (value) => formatMeanDegrees(value.mean_tenths)),
    row(t('statsMedian'), (value) => formatMeanDegrees(value.median_tenths)),
    row(t('statsMin'), (value) => extreme(value.min_tenths, value.coldest_dates)),
    row(t('statsMax'), (value) => extreme(value.max_tenths, value.warmest_dates)),
    row(t('statsCount'), (value) => t('statsCountOf', { n: String(value.n) })),
    row(t('statsAnomaly'), (value) => formatSignedDegrees(value.anomaly_tenths)),
    row(t('statsPreviousMean', { year: String(yearNumber.value - 1) }), (value) =>
      formatMeanDegrees(value.previous_year_mean_tenths),
    ),
  ];
});

/** Jahre mit weniger als 58 von 72 Stichtagen sind nicht belastbar (SPEC 7.1). */
const unreliable = computed(() =>
  READING_FIELDS.filter(
    (name) => statistics.value !== null && !statistics.value.summary[name].reliable,
  ).map((name) =>
    t('statsUnreliableYear', {
      field: t(FIELD_KEYS[name]),
      n: String(statistics.value?.summary[name].n ?? 0),
    }),
  ),
);

/** Name der Station, solange sie eingeblendet ist, sonst null. */
const stationName = computed(() => {
  const station = statistics.value?.station ?? null;
  return station !== null && showStation.value ? stationLabel(station) : null;
});

const chartOption = computed(() =>
  statistics.value === null
    ? null
    : yearChartOption({
        slots: statistics.value.slots,
        field: field.value,
        monthLabels,
        seriesName: String(yearNumber.value),
        medianName: t('yearMedianName', period.value),
        bandName: t('yearBandName', period.value),
        stationName: stationName.value,
      }),
);

const pointLine = computed(() => {
  const slot = point.value === null ? undefined : statistics.value?.slots[point.value];
  if (slot === undefined) {
    return t('chartPointHint');
  }
  const band = slot[`band_${field.value}`];
  const values = {
    date: formatDayMonth(slot.reading_date),
    value: formatTenths(slot[`${field.value}_tenths`]),
  };
  const line =
    band === null
      ? t('yearPointLineNoBand', values)
      : t('yearPointLine', {
          ...values,
          median: `${formatMeanDegrees(band.median)} °C`,
          p10: formatMeanDegrees(band.p10),
          p90: formatMeanDegrees(band.p90),
        });
  return stationName.value === null
    ? line
    : t('stationPointValue', {
        line,
        value: formatTenths(slot[`station_${field.value}_tenths`] ?? null),
      });
});

async function load(): Promise<void> {
  failed.value = false;
  statistics.value = null;
  point.value = null;
  try {
    statistics.value = await fetchYearStatistics(api, yearNumber.value);
  } catch {
    failed.value = true;
  }
}

watch(
  () => props.year,
  () => void load(),
  { immediate: true },
);
</script>

<template>
  <div class="page page--wide stats">
    <PageHeader :title="year" :back-to="`/history?month=${year}-01`" follow-history />

    <nav class="stats-nav">
      <RouterLink
        v-if="yearNumber > FIRST_YEAR"
        :to="`/year/${yearNumber - 1}`"
        replace
        class="button button--small"
        data-test="earlier"
      >
        {{ t('yearEarlier') }}
      </RouterLink>
      <RouterLink
        v-if="yearNumber < thisYear"
        :to="`/year/${yearNumber + 1}`"
        replace
        class="button button--small"
        data-test="later"
      >
        {{ t('yearLater') }}
      </RouterLink>
    </nav>

    <ConnectionFailed v-if="failed" />

    <div v-if="statistics" class="stats-grid">
      <div class="stack stats-side">
        <section class="card stack">
          <h2 class="section-title">{{ t('statsTitle') }}</h2>
          <p v-if="statistics.running" class="notice" data-test="running">{{ t('yearRunning') }}</p>
          <table class="data-table data-table--wrap" data-test="summary">
            <thead>
              <tr>
                <th scope="col">
                  <span class="visually-hidden">{{ t('dayMetricColumn') }}</span>
                </th>
                <th v-for="name in READING_FIELDS" :key="name" scope="col">
                  {{ t(FIELD_KEYS[name]) }}
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in statRows" :key="row.label">
                <th scope="row">{{ row.label }}</th>
                <td v-for="(cell, index) in row.cells" :key="index">
                  {{ cell.value }}
                  <span v-if="cell.detail" class="cell-detail">{{ cell.detail }}</span>
                </td>
              </tr>
            </tbody>
          </table>
          <p class="unit-note">{{ t('unitNote') }}</p>
          <p v-for="line in unreliable" :key="line" data-test="unreliable">{{ line }}</p>
        </section>
      </div>

      <div class="stack stats-course">
        <section class="card stack">
          <h2 class="section-title">{{ t('yearCourseTitle') }}</h2>
          <FieldChoice v-model="field" />
          <StationToggle v-if="statistics.station" :field="field" />
          <ChartView
            v-if="chartOption"
            downloadable
            :option="chartOption"
            :source="stationName ? t('stationComparisonSource') : null"
            :label="t('yearChartLabel', { field: t(FIELD_KEYS[field]), year })"
            @point="point = $event"
          />
          <p class="chart-point" aria-live="polite" data-test="point">{{ pointLine }}</p>
          <p data-test="band-hint">{{ t('yearBandHint') }}</p>
        </section>

        <section class="card stack">
          <h2 class="section-title">{{ t('yearMonthsTitle') }}</h2>
          <table class="data-table" data-test="months">
            <thead>
              <tr>
                <th scope="col">{{ t('yearMonthColumn') }}</th>
                <th scope="col">{{ t('statsMean') }}</th>
                <th scope="col" class="wide-only">{{ t('statsMin') }}</th>
                <th scope="col" class="wide-only">{{ t('statsMax') }}</th>
                <th scope="col">{{ t('monthUsualColumn') }}</th>
                <th scope="col" data-export="skip">
                  <span class="visually-hidden">{{ t('dayOpen') }}</span>
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in statistics.months" :key="row.month" class="link-row">
                <th scope="row">
                  <RouterLink :to="`/month/${year}-${String(row.month).padStart(2, '0')}`">
                    {{ monthLabels[row.month - 1] }}
                  </RouterLink>
                </th>
                <td :class="{ unreliable: !row[field].reliable }">
                  {{ formatMeanDegrees(row[field].mean_tenths) }}
                </td>
                <td class="wide-only">{{ formatDegrees(row[field].min_tenths) }}</td>
                <td class="wide-only">{{ formatDegrees(row[field].max_tenths) }}</td>
                <td>{{ formatMeanDegrees(row[field].reference_mean_tenths) }}</td>
                <td class="row-chevron" aria-hidden="true">›</td>
              </tr>
            </tbody>
          </table>
          <p class="unit-note">{{ t('unitNote') }}</p>
        </section>
      </div>
    </div>
    <ExportBar />
  </div>
</template>
