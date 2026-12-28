<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { api } from '../api/client';
import type { ReadingField } from '../api/history';
import {
  fetchStationComparison,
  type AnomalySummary,
  type StationComparison,
} from '../api/station-comparison';
import { stationChartOption } from '../charts/station-chart';
import ChartView from '../components/ChartView.vue';
import ConnectionFailed from '../components/ConnectionFailed.vue';
import ExportBar from '../components/ExportBar.vue';
import FieldChoice from '../components/FieldChoice.vue';
import PageHeader from '../components/PageHeader.vue';
import { FIELD_KEYS } from '../fields';
import {
  formatDayMonth,
  formatDayMonthShort,
  formatDegrees,
  formatMonthShort,
  formatShortDate,
  formatSignedDegrees,
  formatTenths,
} from '../format';
import { t } from '../i18n';
import { stationLabel } from '../station-view';
import { berlinClock } from '../target-time';

/** Vergleich mit der Wetterstation, A15 (SPEC 7.5). Jahr aus der Adresse, vierstellig. */
const props = defineProps<{ year: string }>();

const FIRST_YEAR = 1979;
const thisYear = Number(berlinClock(new Date()).date.slice(0, 4));
const monthLabels = Array.from({ length: 12 }, (_, index) => formatMonthShort(index + 1));

const comparison = ref<StationComparison | null>(null);
const failed = ref(false);
const field = ref<ReadingField>('current');
const point = ref<number | null>(null);

const yearNumber = computed(() => Number(props.year));
const data = computed(() =>
  comparison.value !== null && comparison.value.station !== null ? comparison.value : null,
);
const stationName = computed(() => (data.value === null ? '' : stationLabel(data.value.station)));

const chartOption = computed(() =>
  data.value === null
    ? null
    : stationChartOption({
        slots: data.value.slots,
        field: field.value,
        monthLabels,
        seriesName: props.year,
        stationName: stationName.value,
      }),
);

const pointLine = computed(() => {
  const slot = point.value === null ? undefined : data.value?.slots[point.value];
  if (slot === undefined) {
    return t('chartPointHint');
  }
  return t('comparisonPointLine', {
    date: formatDayMonth(slot.reading_date),
    own: formatTenths(slot[`${field.value}_tenths`]),
    station: formatTenths(slot[`station_${field.value}_tenths`]),
  });
});

/** Mittel, Median und n einer Gruppe für die gewählte Messgröße. */
function summaryCells(summary: AnomalySummary): string[] {
  return [
    formatSignedDegrees(summary.mean_tenths),
    formatSignedDegrees(summary.median_tenths),
    String(summary.n),
  ];
}

async function load(): Promise<void> {
  failed.value = false;
  comparison.value = null;
  point.value = null;
  try {
    comparison.value = await fetchStationComparison(api, yearNumber.value);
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
    <PageHeader :title="t('comparisonTitle', { year })" back-to="/analysis/more" follow-history />

    <nav class="stats-nav">
      <RouterLink
        v-if="yearNumber > FIRST_YEAR"
        :to="`/station/${yearNumber - 1}`"
        replace
        class="button button--small"
        data-test="earlier"
      >
        {{ t('yearEarlier') }}
      </RouterLink>
      <RouterLink
        v-if="yearNumber < thisYear"
        :to="`/station/${yearNumber + 1}`"
        replace
        class="button button--small"
        data-test="later"
      >
        {{ t('yearLater') }}
      </RouterLink>
    </nav>

    <ConnectionFailed v-if="failed" />
    <p v-if="comparison && !data" class="notice" data-test="no-station">
      {{ t('comparisonNoStation') }}
    </p>

    <template v-if="data">
      <FieldChoice v-model="field" />
      <div class="stats-grid">
        <div class="stack stats-side">
          <section class="card stack">
            <h2 class="section-title">{{ t('comparisonMonthsTitle') }}</h2>
            <table class="data-table" data-test="months">
              <thead>
                <tr>
                  <th scope="col">{{ t('yearMonthColumn') }}</th>
                  <th scope="col">{{ t('statsMean') }}</th>
                  <th scope="col">{{ t('statsMedian') }}</th>
                  <th scope="col">n</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in data.months" :key="row.month">
                  <th scope="row">{{ monthLabels[row.month - 1] }}</th>
                  <td v-for="(cell, index) in summaryCells(row[field])" :key="index">
                    {{ cell }}
                  </td>
                </tr>
              </tbody>
            </table>
          </section>

          <section class="card stack">
            <h2 class="section-title">{{ t('comparisonLargestTitle') }}</h2>
            <table v-if="data.largest[field].length" class="data-table" data-test="largest">
              <thead>
                <tr>
                  <th scope="col">{{ t('monthDateColumn') }}</th>
                  <th scope="col">{{ t('comparisonOwnColumn') }}</th>
                  <th scope="col">{{ t('comparisonStationColumn') }}</th>
                  <th scope="col">{{ t('comparisonDifferenceColumn') }}</th>
                  <th scope="col" data-export="skip">
                    <span class="visually-hidden">{{ t('dayOpen') }}</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="entry in data.largest[field]" :key="entry.reading_date" class="link-row">
                  <th scope="row">
                    <RouterLink :to="`/day/${entry.reading_date}`">
                      {{ formatShortDate(entry.reading_date) }}
                    </RouterLink>
                  </th>
                  <td>{{ formatDegrees(entry.own_tenths) }}</td>
                  <td>{{ formatDegrees(entry.station_tenths) }}</td>
                  <td>{{ formatSignedDegrees(entry.anomaly_tenths) }}</td>
                  <td class="row-chevron" aria-hidden="true">›</td>
                </tr>
              </tbody>
            </table>
            <p v-else data-test="largest-empty">{{ t('comparisonLargestEmpty') }}</p>
          </section>

          <section class="card stack">
            <h2 class="section-title">{{ t('comparisonYearsTitle') }}</h2>
            <table class="data-table" data-test="years">
              <thead>
                <tr>
                  <th scope="col">{{ t('comparisonYearColumn') }}</th>
                  <th scope="col">{{ t('statsMean') }}</th>
                  <th scope="col">{{ t('statsMedian') }}</th>
                  <th scope="col">n</th>
                  <th scope="col" data-export="skip">
                    <span class="visually-hidden">{{ t('dayOpen') }}</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in [...data.years].reverse()" :key="row.year" class="link-row">
                  <th scope="row">
                    <RouterLink :to="`/station/${row.year}`" replace>{{ row.year }}</RouterLink>
                  </th>
                  <td v-for="(cell, index) in summaryCells(row[field])" :key="index">
                    {{ cell }}
                  </td>
                  <td class="row-chevron" aria-hidden="true">›</td>
                </tr>
              </tbody>
            </table>
          </section>
        </div>

        <div class="stack stats-course">
          <section class="card stack">
            <h2 class="section-title">{{ t('comparisonCourseTitle') }}</h2>
            <ChartView
              v-if="chartOption"
              downloadable
              :option="chartOption"
              :source="t('stationComparisonSource')"
              :label="t('comparisonChartLabel', { field: t(FIELD_KEYS[field]), year })"
              @point="point = $event"
            />
            <p class="chart-point" aria-live="polite" data-test="point">{{ pointLine }}</p>
            <div class="chart-notes">
              <p>{{ t('stationHelp') }}</p>
              <p v-if="field === 'current'">{{ t('stationTimeHint') }}</p>
              <p class="chart-source" data-export-source>{{ t('stationComparisonSource') }}</p>
            </div>
          </section>

          <section class="card stack">
            <h2 class="section-title">{{ t('comparisonSlotsTitle') }}</h2>
            <table class="data-table" data-test="slots">
              <thead>
                <tr>
                  <th scope="col">{{ t('monthDateColumn') }}</th>
                  <th scope="col">{{ t('comparisonOwnColumn') }}</th>
                  <th scope="col">{{ t('comparisonStationColumn') }}</th>
                  <th scope="col">{{ t('comparisonDifferenceColumn') }}</th>
                  <th scope="col" data-export="skip">
                    <span class="visually-hidden">{{ t('dayOpen') }}</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="slot in data.slots" :key="slot.reading_date" class="link-row">
                  <th scope="row">
                    <RouterLink :to="`/day/${slot.reading_date}`">
                      {{ formatDayMonthShort(slot.reading_date) }}
                    </RouterLink>
                  </th>
                  <td>{{ formatDegrees(slot[`${field}_tenths`]) }}</td>
                  <td>{{ formatDegrees(slot[`station_${field}_tenths`]) }}</td>
                  <td>
                    {{ formatSignedDegrees(slot[`anomaly_${field}_tenths`]) }}
                    <span
                      v-if="slot.previous_missing && slot[`anomaly_${field}_tenths`] !== null"
                      data-test="uncounted"
                      >{{ t('comparisonUncounted') }}</span
                    >
                  </td>
                  <td class="row-chevron" aria-hidden="true">›</td>
                </tr>
              </tbody>
            </table>
            <p class="unit-note">{{ t('comparisonNote') }}</p>
          </section>
        </div>
      </div>
    </template>
    <ExportBar />
  </div>
</template>
