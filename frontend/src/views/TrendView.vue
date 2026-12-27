<script setup lang="ts">
import ConnectionFailed from '../components/ConnectionFailed.vue';
import { computed, onMounted, ref } from 'vue';
import { api } from '../api/client';
import type { ReadingField } from '../api/history';
import { fetchTrend, type Trend, type TrendStatistics, type TrendYear } from '../api/trend';
import { trendChartOption } from '../charts/trend-chart';
import ExportBar from '../components/ExportBar.vue';
import ChartView from '../components/ChartView.vue';
import ChoiceGroup from '../components/ChoiceGroup.vue';
import FieldChoice from '../components/FieldChoice.vue';
import PageHeader from '../components/PageHeader.vue';
import { FIELD_KEYS } from '../fields';
import { formatSignedDegrees } from '../format';
import { t } from '../i18n';

/** Trend A12 (SPEC 7.3): Jahresabweichungen und Steigung je Jahrzehnt. */
type Start = '1996' | '1979';

const statistics = ref<TrendStatistics | null>(null);
const failed = ref(false);
const field = ref<ReadingField>('current');
const start = ref<Start>('1996');
const point = ref<number | null>(null);

const startOptions = computed(() =>
  (['1996', '1979'] as const).map((value) => ({
    value,
    label: t('trendSince', { year: value }),
  })),
);

const data = computed(() => statistics.value?.[field.value] ?? null);
const chosenTrend = computed(
  () => data.value?.trends.find((trend) => trend.start_year === Number(start.value)) ?? null,
);
/** Neueste Jahre oben, wie in den anderen Jahreslisten. */
const tableYears = computed(() => [...(data.value?.years ?? [])].reverse());

function slopeLine(trend: Trend): string {
  return trend.slope_tenths_per_decade === null
    ? t('trendSlopeNone', { year: String(trend.start_year) })
    : t('trendSlope', {
        year: String(trend.start_year),
        slope: formatSignedDegrees(trend.slope_tenths_per_decade),
        n: String(trend.n_years),
      });
}

function counts(year: TrendYear): boolean {
  return year.reliable && !year.running;
}

const chartOption = computed(() =>
  data.value === null
    ? null
    : trendChartOption({
        years: data.value.years,
        line: chosenTrend.value?.line ?? null,
        barName: t('statsAnomaly'),
        lineName: t('trendLineName', { year: start.value }),
        thermometerLabel: t('chartThermometer'),
      }),
);

const pointLine = computed(() => {
  const year = point.value === null ? undefined : data.value?.years[point.value];
  if (year === undefined) {
    return t('chartPointHint');
  }
  const values = {
    year: String(year.year),
    anomaly: formatSignedDegrees(year.anomaly_tenths),
    n: String(year.n),
  };
  if (year.anomaly_tenths === null) {
    return t('trendPointEmpty', values);
  }
  if (year.running) {
    return t('trendPointRunning', values);
  }
  return counts(year) ? t('trendPointLine', values) : t('trendPointIncomplete', values);
});

onMounted(async () => {
  try {
    statistics.value = await fetchTrend(api);
  } catch {
    failed.value = true;
  }
});
</script>

<template>
  <div class="page page--wide stats">
    <PageHeader :title="t('trendTitle')" back-to="/analysis/more" follow-history />

    <ConnectionFailed v-if="failed" />

    <div v-if="statistics && data" class="stats-grid">
      <div class="stack stats-side">
        <section class="card stack">
          <h2 class="section-title">{{ t('trendSlopeTitle') }}</h2>
          <p v-for="trend in data.trends" :key="trend.start_year" data-test="slope">
            {{ slopeLine(trend) }}
          </p>
          <p data-test="basis">
            {{
              t('trendBasis', {
                start: String(statistics.reference_period.start_year),
                end: String(statistics.reference_period.end_year),
                n: String(statistics.year_threshold),
              })
            }}
          </p>
        </section>

        <section class="card stack">
          <h2 class="section-title">{{ t('trendYearsTitle') }}</h2>
          <table class="data-table" data-test="years">
            <thead>
              <tr>
                <th scope="col">{{ t('trendYearColumn') }}</th>
                <th scope="col">{{ t('trendAnomalyColumn') }}</th>
                <th scope="col">{{ t('trendCountColumn') }}</th>
                <th scope="col" data-export="skip">
                  <span class="visually-hidden">{{ t('dayOpen') }}</span>
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="year in tableYears"
                :key="year.year"
                :class="['link-row', { unreliable: !counts(year) }]"
              >
                <th scope="row">
                  <RouterLink :to="`/year/${year.year}`">{{ year.year }}</RouterLink>
                </th>
                <td>{{ formatSignedDegrees(year.anomaly_tenths) }}</td>
                <td>{{ year.n }}</td>
                <td class="row-chevron" aria-hidden="true">›</td>
              </tr>
            </tbody>
          </table>
          <p class="unit-note">{{ t('unitNote') }}</p>
          <p>{{ t('trendTableHint') }}</p>
        </section>
      </div>

      <div class="stack stats-course">
        <section class="card stack">
          <h2 class="section-title">{{ t('trendChartTitle') }}</h2>
          <FieldChoice v-model="field" />
          <ChoiceGroup
            v-model="start"
            :label="t('trendStartChoice')"
            :options="startOptions"
            name="start"
          />
          <ChartView
            v-if="chartOption"
            downloadable
            :option="chartOption"
            :label="t('trendChartLabel', { field: t(FIELD_KEYS[field]) })"
            @point="point = $event"
          />
          <p class="chart-point" aria-live="polite" data-test="point">{{ pointLine }}</p>
          <p data-test="colors">{{ t('trendColorsHint') }}</p>
        </section>
      </div>
    </div>
    <ExportBar />
  </div>
</template>
