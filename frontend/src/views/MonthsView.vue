<script setup lang="ts">
import ConnectionFailed from '../components/ConnectionFailed.vue';
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { api } from '../api/client';
import type { ReadingField } from '../api/history';
import { fetchMonthOverYears, type MonthOverYears, type PeriodYear } from '../api/periods';
import { yearsChartOption } from '../charts/years-chart';
import ExportBar from '../components/ExportBar.vue';
import ChartView from '../components/ChartView.vue';
import FieldChoice from '../components/FieldChoice.vue';
import PageHeader from '../components/PageHeader.vue';
import StationToggle from '../components/StationToggle.vue';
import YearRankTable from '../components/YearRankTable.vue';
import { FIELD_KEYS } from '../fields';
import { formatDegrees, formatMeanDegrees, formatMonthName } from '../format';
import { t } from '../i18n';
import { leftOut, periodChartRows, rankRows } from '../period-rows';
import { showStation, stationLabel } from '../station-view';
import { berlinClock } from '../target-time';

/** Ein Monat über alle Jahre, A6 (SPEC 7.3): etwa alle Julis seit 1979. */
const props = defineProps<{ month: string }>();
const router = useRouter();

const thisYear = Number(berlinClock(new Date()).date.slice(0, 4));
const months = Array.from({ length: 12 }, (_, index) => index + 1);

const statistics = ref<MonthOverYears | null>(null);
const failed = ref(false);
const field = ref<ReadingField>('current');
const point = ref<number | null>(null);

const monthNumber = computed(() => Number(props.month));
const chosen = computed({
  get: () => monthNumber.value,
  set: (value: number) => void router.replace(`/months/${value}`),
});
const monthName = computed(() => formatMonthName(monthNumber.value));
const data = computed(() => statistics.value?.[field.value] ?? null);
const period = computed(() => {
  const span = statistics.value?.reference_period;
  return { start: String(span?.start_year ?? ''), end: String(span?.end_year ?? '') };
});

const summaryRows = computed(() => {
  const value = data.value;
  if (value === null) {
    return [];
  }
  return [
    { label: t('statsMean'), value: formatMeanDegrees(value.summary.mean_tenths) },
    { label: t('statsMedian'), value: formatMeanDegrees(value.summary.median_tenths) },
    { label: t('statsMin'), value: formatDegrees(value.summary.min_tenths) },
    { label: t('statsMax'), value: formatDegrees(value.summary.max_tenths) },
    { label: t('periodValueCount'), value: String(value.summary.n) },
    {
      label: t('dayRowMean', period.value),
      value: formatMeanDegrees(value.reference.mean_tenths),
    },
  ];
});

const ranking = computed(() =>
  data.value === null
    ? []
    : rankRows(
        data.value.ranking,
        data.value.years,
        (year) => `/month/${year}-${String(monthNumber.value).padStart(2, '0')}`,
      ),
);

function reason(entry: PeriodYear): string {
  return entry.running
    ? t('periodLeftOutRunning', { year: String(entry.year) })
    : t('periodLeftOutFew', { year: String(entry.year), n: String(entry.n) });
}

const leftOutLine = computed(() =>
  data.value === null ? '' : leftOut(data.value.years).map(reason).join(', '),
);

/** Name der Station, solange sie eingeblendet ist, sonst null. */
const stationName = computed(() => {
  const station = statistics.value?.station ?? null;
  return station !== null && showStation.value ? stationLabel(station) : null;
});

const chartOption = computed(() =>
  statistics.value === null || data.value === null
    ? null
    : yearsChartOption({
        years: periodChartRows(statistics.value),
        field: field.value,
        year: thisYear,
        meanTenths: data.value.reference.mean_tenths,
        meanLabel: t('dayRowMean', period.value),
        seriesName: t(FIELD_KEYS[field.value]),
        thermometerLabel: t('chartThermometer'),
        station:
          stationName.value === null
            ? null
            : {
                name: stationName.value,
                tenths: data.value.years.map((entry) => entry.station_mean_tenths ?? null),
              },
      }),
);

const pointLine = computed(() => {
  const entry = data.value?.years.find((candidate) => candidate.year === point.value);
  if (entry === undefined) {
    return t('chartPointHint');
  }
  const line =
    entry.mean_tenths === null
      ? t('trendPointEmpty', { year: String(entry.year) })
      : t('periodPointLine', {
          name: `${monthName.value} ${entry.year}`,
          mean: formatMeanDegrees(entry.mean_tenths),
          n: String(entry.n),
        });
  const station = entry.station_mean_tenths ?? null;
  return stationName.value === null
    ? line
    : t('stationPointValue', {
        line,
        value: station === null ? '–' : `${formatMeanDegrees(station)} °C`,
      });
});

async function load(): Promise<void> {
  failed.value = false;
  statistics.value = null;
  point.value = null;
  try {
    statistics.value = await fetchMonthOverYears(api, monthNumber.value);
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
    <PageHeader
      :title="t('monthsTitle', { month: monthName })"
      back-to="/analysis/more"
      follow-history
    />

    <label class="field month-choice">
      <span class="field-label">{{ t('monthsChoice') }}</span>
      <select v-model.number="chosen" class="select" data-test="month">
        <option v-for="value in months" :key="value" :value="value">
          {{ formatMonthName(value) }}
        </option>
      </select>
    </label>
    <FieldChoice v-model="field" />
    <StationToggle v-if="statistics?.station" :field="field" />

    <ConnectionFailed v-if="failed" />

    <div v-if="data" class="stats-grid">
      <div class="stack stats-side">
        <section class="card stack">
          <h2 class="section-title">{{ t('statsTitle') }}</h2>
          <table class="data-table" data-test="summary">
            <tbody>
              <tr v-for="row in summaryRows" :key="row.label">
                <th scope="row">{{ row.label }}</th>
                <td>{{ row.value }}</td>
              </tr>
            </tbody>
          </table>
          <p class="unit-note">{{ t('unitNote') }}</p>
        </section>

        <section class="card stack">
          <h2 class="section-title">{{ t('periodRankingTitle') }}</h2>
          <YearRankTable
            :columns="[t('statsMean'), t('periodValueCount')]"
            :rows="ranking"
            name="ranking"
          />
          <p v-if="leftOutLine" data-test="left-out">
            {{ t('periodLeftOut', { years: leftOutLine }) }}
          </p>
        </section>
      </div>

      <div class="stack stats-course">
        <section class="card stack">
          <h2 class="section-title">{{ t('monthsChartTitle', { month: monthName }) }}</h2>
          <ChartView
            v-if="chartOption"
            downloadable
            :option="chartOption"
            :source="stationName ? t('stationComparisonSource') : null"
            :label="t('monthsChartLabel', { month: monthName, field: t(FIELD_KEYS[field]) })"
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
.month-choice {
  max-width: 20rem;
}
</style>
