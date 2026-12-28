<script setup lang="ts">
import ConnectionFailed from '../components/ConnectionFailed.vue';
import { computed, ref, watch } from 'vue';
import { api } from '../api/client';
import { READING_FIELDS, type ReadingField } from '../api/history';
import { fetchMonthStatistics, type MonthField, type MonthStatistics } from '../api/statistics';
import { shiftMonth } from '../calendar';
import { monthChartOption } from '../charts/month-chart';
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
  formatMonthYear,
  formatSignedDegrees,
  formatTenths,
} from '../format';
import { t } from '../i18n';
import { showStation, stationLabel } from '../station-view';
import { berlinClock } from '../target-time';

/** „JJJJ-MM“ aus der Adresse. */
const props = defineProps<{ month: string }>();

const FIRST_MONTH = '1979-01';
const thisMonth = berlinClock(new Date()).date.slice(0, 7);

const statistics = ref<MonthStatistics | null>(null);
const failed = ref(false);
const field = ref<ReadingField>('current');
const point = ref<number | null>(null);

const year = computed(() => Number(props.month.slice(0, 4)));
const monthNumber = computed(() => Number(props.month.slice(5, 7)));
const title = computed(() => formatMonthYear(year.value, monthNumber.value));
const period = computed(() => {
  const span = statistics.value?.reference_period;
  return span === undefined
    ? { start: '', end: '' }
    : { start: String(span.start_year), end: String(span.end_year) };
});

interface StatRow {
  label: string;
  cells: string[];
}

const statRows = computed<StatRow[]>(() => {
  const summary = statistics.value?.summary;
  if (summary === undefined) {
    return [];
  }
  const row = (label: string, cell: (value: MonthField) => string): StatRow => ({
    label,
    cells: READING_FIELDS.map((name) => cell(summary[name])),
  });
  return [
    row(t('statsMean'), (value) => formatMeanDegrees(value.mean_tenths)),
    row(t('statsMedian'), (value) => formatMeanDegrees(value.median_tenths)),
    row(t('statsMin'), (value) => formatDegrees(value.min_tenths)),
    row(t('statsMax'), (value) => formatDegrees(value.max_tenths)),
    row(t('statsCount'), (value) => String(value.n)),
    row(t('statsAnomaly'), (value) => formatSignedDegrees(value.anomaly_tenths)),
    row(t('statsPreviousMean', { year: String(year.value - 1) }), (value) =>
      formatMeanDegrees(value.previous_year.mean_tenths),
    ),
    row(t('statsReferenceMean', period.value), (value) =>
      formatMeanDegrees(value.reference.mean_tenths),
    ),
  ];
});

/** Monatsmittel aus weniger als drei Werten sind nicht belastbar (SPEC 7.1). */
const unreliable = computed(() =>
  READING_FIELDS.filter(
    (name) => statistics.value !== null && !statistics.value.summary[name].reliable,
  ).map((name) =>
    t('statsUnreliableMonth', {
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
    : monthChartOption({
        slots: statistics.value.slots,
        field: field.value,
        labels: statistics.value.slots.map((slot) => formatDayMonthShort(slot.reading_date)),
        seriesName: String(year.value),
        referenceName: t('monthReferenceName', period.value),
        stationName: stationName.value,
      }),
);

const pointLine = computed(() => {
  const slot = point.value === null ? undefined : statistics.value?.slots[point.value];
  if (slot === undefined) {
    return t('chartPointHint');
  }
  const usual = slot[`reference_${field.value}_tenths`];
  const line = t('monthPointLine', {
    date: formatDayMonth(slot.reading_date),
    value: formatTenths(slot[`${field.value}_tenths`]),
    usual: usual === null ? '–' : `${formatMeanDegrees(usual)} °C`,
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
    statistics.value = await fetchMonthStatistics(api, year.value, monthNumber.value);
  } catch {
    failed.value = true;
  }
}

watch(
  () => props.month,
  () => void load(),
  { immediate: true },
);
</script>

<template>
  <div class="page page--wide stats">
    <PageHeader :title="title" :back-to="`/history?month=${month}`" follow-history />

    <nav class="stats-nav">
      <RouterLink
        v-if="month > FIRST_MONTH"
        :to="`/month/${shiftMonth(month, -1)}`"
        replace
        class="button button--small"
        data-test="earlier"
      >
        {{ t('monthEarlier') }}
      </RouterLink>
      <RouterLink :to="`/year/${year}`" class="button button--small" data-test="open-year">
        {{ t('openYear', { year: String(year) }) }}
      </RouterLink>
      <RouterLink
        v-if="month < thisMonth"
        :to="`/month/${shiftMonth(month, 1)}`"
        replace
        class="button button--small"
        data-test="later"
      >
        {{ t('monthLater') }}
      </RouterLink>
    </nav>

    <ConnectionFailed v-if="failed" />

    <div v-if="statistics" class="stats-grid">
      <section class="card stack">
        <h2 class="section-title">{{ t('statsTitle') }}</h2>
        <p v-if="statistics.running" class="notice" data-test="running">{{ t('monthRunning') }}</p>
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
              <td v-for="(cell, index) in row.cells" :key="index">{{ cell }}</td>
            </tr>
          </tbody>
        </table>
        <p class="unit-note">{{ t('unitNote') }}</p>
        <p v-for="line in unreliable" :key="line" data-test="unreliable">{{ line }}</p>
      </section>

      <section class="card stack stats-course">
        <h2 class="section-title">{{ t('monthCourseTitle') }}</h2>
        <FieldChoice v-model="field" />
        <StationToggle v-if="statistics.station" :field="field" />
        <div class="course">
          <div>
            <ChartView
              v-if="chartOption"
              downloadable
              :option="chartOption"
              :source="stationName ? t('stationComparisonSource') : null"
              :label="t('monthChartLabel', { field: t(FIELD_KEYS[field]), month: title })"
              @point="point = $event"
            />
            <p class="chart-point" aria-live="polite" data-test="point">{{ pointLine }}</p>
          </div>
          <div>
            <table class="data-table" data-test="slots">
              <thead>
                <tr>
                  <th scope="col">{{ t('monthDateColumn') }}</th>
                  <th scope="col">{{ year }}</th>
                  <th scope="col">{{ year - 1 }}</th>
                  <th scope="col">{{ t('monthUsualColumn') }}</th>
                  <th v-if="stationName" scope="col" data-test="station-column">
                    {{ t('stationColumn') }}
                  </th>
                  <th scope="col" data-export="skip">
                    <span class="visually-hidden">{{ t('dayOpen') }}</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="slot in statistics.slots" :key="slot.slot" class="link-row">
                  <th scope="row">
                    <RouterLink :to="`/day/${slot.reading_date}`">
                      {{ formatDayMonthShort(slot.reading_date) }}
                    </RouterLink>
                  </th>
                  <td>{{ formatDegrees(slot[`${field}_tenths`]) }}</td>
                  <td>{{ formatDegrees(slot[`previous_${field}_tenths`]) }}</td>
                  <td>{{ formatMeanDegrees(slot[`reference_${field}_tenths`]) }}</td>
                  <td v-if="stationName">
                    {{ formatDegrees(slot[`station_${field}_tenths`] ?? null) }}
                  </td>
                  <td class="row-chevron" aria-hidden="true">›</td>
                </tr>
              </tbody>
            </table>
            <p class="unit-note">{{ t('unitNote') }}</p>
          </div>
        </div>
      </section>
    </div>
    <ExportBar />
  </div>
</template>
