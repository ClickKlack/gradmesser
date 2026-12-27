<script setup lang="ts">
import ConnectionFailed from '../components/ConnectionFailed.vue';
import { computed, onMounted, ref } from 'vue';
import { api } from '../api/client';
import type { ReadingField } from '../api/history';
import {
  fetchSeasons,
  SEASONS,
  type PeriodYear,
  type SeasonName,
  type SeasonStatistics,
  type SeasonYear,
} from '../api/periods';
import { yearsChartOption } from '../charts/years-chart';
import ExportBar from '../components/ExportBar.vue';
import ChartView from '../components/ChartView.vue';
import ChoiceGroup from '../components/ChoiceGroup.vue';
import FieldChoice from '../components/FieldChoice.vue';
import PageHeader from '../components/PageHeader.vue';
import YearRankTable from '../components/YearRankTable.vue';
import { FIELD_KEYS } from '../fields';
import { formatMeanDegrees, formatSignedDegrees } from '../format';
import { t } from '../i18n';
import type { TextKey } from '../locales/de';
import { leftOut, periodChartRows, rankRows } from '../period-rows';
import { berlinClock } from '../target-time';

/** Jahreszeiten über alle Jahre, A7 (SPEC 7.3). */
const SEASON_KEYS: { [season in SeasonName]: TextKey } = {
  winter: 'seasonWinter',
  spring: 'seasonSpring',
  summer: 'seasonSummer',
  autumn: 'seasonAutumn',
};

const thisYear = Number(berlinClock(new Date()).date.slice(0, 4));

const statistics = ref<SeasonStatistics | null>(null);
const failed = ref(false);
const season = ref<SeasonName>('winter');
const field = ref<ReadingField>('current');
const point = ref<number | null>(null);

const seasonOptions = SEASONS.map((value) => ({ value, label: t(SEASON_KEYS[value]) }));
const seasonName = computed(() => t(SEASON_KEYS[season.value]));
const fields = computed(() => statistics.value?.seasons[season.value] ?? null);
const data = computed(() => fields.value?.[field.value] ?? null);
const period = computed(() => {
  const span = statistics.value?.reference_period;
  return { start: String(span?.start_year ?? ''), end: String(span?.end_year ?? '') };
});

const ranking = computed(() =>
  data.value === null
    ? []
    : rankRows(
        data.value.ranking,
        data.value.years,
        (year) => `/year/${year}`,
        (entry: SeasonYear) => [formatSignedDegrees(entry.anomaly_tenths)],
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

const chartOption = computed(() =>
  fields.value === null || data.value === null
    ? null
    : yearsChartOption({
        years: periodChartRows(fields.value),
        field: field.value,
        year: thisYear,
        meanTenths: data.value.reference.mean_tenths,
        meanLabel: t('dayRowMean', period.value),
        seriesName: t(FIELD_KEYS[field.value]),
        thermometerLabel: t('chartThermometer'),
      }),
);

const pointLine = computed(() => {
  const entry = data.value?.years.find((candidate) => candidate.year === point.value);
  if (entry === undefined) {
    return t('chartPointHint');
  }
  return entry.mean_tenths === null
    ? t('trendPointEmpty', { year: String(entry.year) })
    : t('periodPointLine', {
        name: `${seasonName.value} ${entry.year}`,
        mean: formatMeanDegrees(entry.mean_tenths),
        n: String(entry.n),
      });
});

onMounted(async () => {
  try {
    statistics.value = await fetchSeasons(api);
  } catch {
    failed.value = true;
  }
});
</script>

<template>
  <div class="page page--wide stats">
    <PageHeader :title="t('seasonsTitle')" back-to="/analysis/more" follow-history />

    <ChoiceGroup
      v-model="season"
      :label="t('seasonsChoice')"
      :options="seasonOptions"
      name="season"
    />
    <FieldChoice v-model="field" />

    <ConnectionFailed v-if="failed" />

    <div v-if="statistics && data" class="stats-grid">
      <div class="stack stats-side">
        <section class="card stack">
          <h2 class="section-title">{{ t('periodRankingTitle') }}</h2>
          <p data-test="usual">
            {{
              t('seasonsUsual', {
                season: seasonName,
                ...period,
                mean: formatMeanDegrees(data.reference.mean_tenths),
              })
            }}
          </p>
          <YearRankTable
            :columns="[t('statsMean'), t('trendAnomalyColumn'), t('periodValueCount')]"
            :rows="ranking"
            name="ranking"
          />
          <p class="unit-note">{{ t('unitNote') }}</p>
          <p v-if="leftOutLine" data-test="left-out">
            {{ t('periodLeftOut', { years: leftOutLine }) }}
          </p>
          <p data-test="rules">
            {{ t('seasonsRules', { n: String(statistics.season_threshold) }) }}
          </p>
        </section>
      </div>

      <div class="stack stats-course">
        <section class="card stack">
          <h2 class="section-title">{{ t('seasonsChartTitle', { season: seasonName }) }}</h2>
          <ChartView
            v-if="chartOption"
            downloadable
            :option="chartOption"
            :label="t('seasonsChartLabel', { season: seasonName, field: t(FIELD_KEYS[field]) })"
            @point="point = $event"
          />
          <p class="chart-point" aria-live="polite" data-test="point">{{ pointLine }}</p>
        </section>
      </div>
    </div>
    <ExportBar />
  </div>
</template>
