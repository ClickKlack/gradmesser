<script setup lang="ts">
import ConnectionFailed from './ConnectionFailed.vue';
import { computed, onMounted, ref } from 'vue';
import { api } from '../api/client';
import { READING_FIELDS, type ReadingField } from '../api/history';
import { fetchOverview, type Overview } from '../api/overview';
import { fetchFrostAndHeat, fetchRecords, type FrostAndHeat, type Records } from '../api/records';
import {
  fetchMonthStatistics,
  fetchYearStatistics,
  type MonthStatistics,
  type YearStatistics,
} from '../api/statistics';
import { MONTH_MAP_HEIGHT, monthMapOption } from '../charts/month-map-chart';
import { yearChartOption } from '../charts/year-chart';
import { FIELD_KEYS } from '../fields';
import {
  formatDayMonth,
  formatMeanDegrees,
  formatMonthShort,
  formatMonthYear,
  formatShortDate,
  formatSignedDegrees,
  formatTenths,
} from '../format';
import { t } from '../i18n';
import { berlinClock } from '../target-time';
import type { CurrentWeather } from '../api/current-weather';
import ChartView from './ChartView.vue';
import CurrentWeatherCard from './CurrentWeatherCard.vue';
import FieldChoice from './FieldChoice.vue';

/**
 * Übersicht am Desktop (SPEC 6.4): links der Hauptbereich mit Jahresverlauf und
 * „Alle Monate seit 1979“, daneben „Aktuelles“ und „Überblick“. Was die
 * Startseite ohnehin zeigt (Ablesestatus, letzte Ablesung), kommt über den Slot.
 * Das aktuelle Wetter steht hier oben im Überblick, damit „Aktuelles“ nicht zu
 * lang wird.
 */
defineProps<{ weather?: CurrentWeather | null }>();
const RECORD_COUNT = 3;
const FROST_YEARS = 10;

const today = berlinClock(new Date()).date;
const year = Number(today.slice(0, 4));
const month = Number(today.slice(5, 7));
const monthLabels = Array.from({ length: 12 }, (_, index) => formatMonthShort(index + 1));

const field = ref<ReadingField>('current');
const yearStatistics = ref<YearStatistics | null>(null);
const overview = ref<Overview | null>(null);
const monthStatistics = ref<MonthStatistics | null>(null);
const records = ref<Records | null>(null);
const frost = ref<FrostAndHeat | null>(null);
const failed = ref(false);
const yearPoint = ref<number | null>(null);
const mapPoint = ref<{ year: number; month: number } | null>(null);

const period = computed(() => {
  const value = overview.value?.reference_period ?? yearStatistics.value?.reference_period;
  return value === undefined
    ? { start: '', end: '' }
    : {
        start: String(value.start_year),
        end: String(value.end_year),
      };
});

const yearOption = computed(() =>
  yearStatistics.value === null
    ? null
    : yearChartOption({
        slots: yearStatistics.value.slots,
        field: field.value,
        monthLabels,
        seriesName: String(year),
        medianName: t('yearMedianName', period.value),
        bandName: t('yearBandName', period.value),
      }),
);

const yearLine = computed(() => {
  const slot = yearPoint.value === null ? undefined : yearStatistics.value?.slots[yearPoint.value];
  if (slot === undefined) {
    return t('chartPointHint');
  }
  return t('overviewYearPoint', {
    date: formatDayMonth(slot.reading_date),
    value: formatTenths(slot[`${field.value}_tenths`]),
  });
});

const mapOption = computed(() =>
  overview.value === null
    ? null
    : monthMapOption({
        years: overview.value.years,
        rows: overview.value.months[field.value].map((row) =>
          row.map((cell) => cell.anomaly_tenths),
        ),
        monthLabels,
        coldLabel: t('heatmapColder'),
        warmLabel: t('heatmapWarmer'),
      }),
);

function mapPointed(value: number[]): void {
  const [x, y] = value;
  const pointedYear = x === undefined ? undefined : overview.value?.years[x];
  if (pointedYear !== undefined && y !== undefined) {
    mapPoint.value = { year: pointedYear, month: y + 1 };
  }
}

const mapLine = computed(() => {
  const point = mapPoint.value;
  const index = point === null ? -1 : (overview.value?.years.indexOf(point.year) ?? -1);
  const cell =
    point === null ? undefined : overview.value?.months[field.value][index]?.[point.month - 1];
  if (point === null || cell === undefined || cell.anomaly_tenths === null) {
    return t('chartPointHint');
  }
  return t('overviewMapPoint', {
    month: formatMonthYear(point.year, point.month),
    anomaly: formatSignedDegrees(cell.anomaly_tenths),
    n: String(cell.n),
  });
});

const frostYears = computed(() =>
  [...(frost.value?.years ?? [])].sort((a, b) => b.year - a.year).slice(0, FROST_YEARS),
);

const recordLists = computed(() => {
  const fields = records.value?.fields;
  return fields === undefined
    ? []
    : [
        {
          key: 'warm',
          title: t('overviewWarmest'),
          items: fields.max.warm.slice(0, RECORD_COUNT),
          tone: 'max',
        },
        {
          key: 'cold',
          title: t('overviewColdest'),
          items: fields.min.cold.slice(0, RECORD_COUNT),
          tone: 'min',
        },
      ];
});

/** Jeder Baustein lädt für sich; fällt einer aus, bleiben die anderen sichtbar. */
async function load<T>(target: { value: T | null }, request: () => Promise<T>): Promise<void> {
  try {
    target.value = await request();
  } catch {
    failed.value = true;
  }
}

onMounted(() => {
  void load(yearStatistics, () => fetchYearStatistics(api, year));
  void load(overview, () => fetchOverview(api));
  void load(monthStatistics, () => fetchMonthStatistics(api, year, month));
  void load(records, () => fetchRecords(api, null));
  void load(frost, () => fetchFrostAndHeat(api));
});
</script>

<template>
  <div class="overview-grid">
    <div class="overview-main stack">
      <ConnectionFailed v-if="failed" data-test="overview-failed" />
      <section class="card stack overview-card">
        <div class="card-head">
          <h2 class="section-title">{{ t('overviewYearTitle', { year: String(year) }) }}</h2>
          <FieldChoice v-model="field" />
        </div>
        <ChartView
          v-if="yearOption"
          class="year-chart"
          :option="yearOption"
          :label="t('yearChartLabel', { field: t(FIELD_KEYS[field]), year: String(year) })"
          @point="yearPoint = $event"
        />
        <p class="chart-point" aria-live="polite" data-test="year-point">{{ yearLine }}</p>
      </section>
      <section class="card stack overview-card">
        <h2 class="section-title">{{ t('overviewMapTitle') }}</h2>
        <ChartView
          v-if="mapOption"
          :option="mapOption"
          :label="t('overviewMapLabel', { field: t(FIELD_KEYS[field]) })"
          :style="{ '--chart-height': `${MONTH_MAP_HEIGHT}px` }"
          @item="mapPointed"
        />
        <p class="chart-point" aria-live="polite" data-test="map-point">{{ mapLine }}</p>
      </section>
    </div>

    <div class="overview-current stack">
      <slot />
      <section v-if="monthStatistics" class="card stack" data-test="month-card">
        <h2 class="section-title">
          {{ t('overviewMonthTitle', { month: formatMonthYear(year, month) }) }}
        </h2>
        <dl class="figures">
          <div v-for="name in READING_FIELDS" :key="name">
            <dt>{{ t(FIELD_KEYS[name]) }}</dt>
            <dd>
              <span class="figure">{{
                formatMeanDegrees(monthStatistics.summary[name].mean_tenths)
              }}</span>
              <span class="figure-detail">{{
                monthStatistics.summary[name].anomaly_tenths === null
                  ? t('overviewCount', { n: String(monthStatistics.summary[name].n) })
                  : t('overviewAnomaly', {
                      anomaly: formatSignedDegrees(monthStatistics.summary[name].anomaly_tenths),
                      n: String(monthStatistics.summary[name].n),
                    })
              }}</span>
            </dd>
          </div>
        </dl>
        <RouterLink :to="`/month/${today.slice(0, 7)}`" class="text-link" data-test="month-link">
          {{ t('overviewMonthLink') }}
        </RouterLink>
      </section>
      <section v-if="overview" class="card stack" data-test="year-to-date">
        <h2 class="section-title">
          {{ t('overviewYearToDateTitle', { year: String(overview.year_to_date.year) }) }}
        </h2>
        <dl class="figures">
          <div v-for="name in READING_FIELDS" :key="name">
            <dt>{{ t(FIELD_KEYS[name]) }}</dt>
            <dd>
              <span class="figure">{{
                formatMeanDegrees(overview.year_to_date[name].mean_tenths)
              }}</span>
              <span class="figure-detail">{{
                overview.year_to_date[name].difference_tenths === null
                  ? t('overviewCount', { n: String(overview.year_to_date[name].n) })
                  : t('overviewPrevious', {
                      difference: formatSignedDegrees(
                        overview.year_to_date[name].difference_tenths,
                      ),
                      year: String(overview.year_to_date.previous_year),
                    })
              }}</span>
            </dd>
          </div>
        </dl>
        <p>{{ t('overviewYearToDateHint') }}</p>
      </section>
    </div>

    <div class="overview-facts stack">
      <CurrentWeatherCard v-if="weather" :weather="weather" />
      <section v-if="records" class="card stack" data-test="records-card">
        <h2 class="section-title">{{ t('analysisRecords') }}</h2>
        <div v-for="list in recordLists" :key="list.key" class="stack record-list">
          <h3 class="list-title">{{ list.title }}</h3>
          <ol class="records">
            <li v-for="item in list.items" :key="item.reading_date">
              <span>{{ formatShortDate(item.reading_date) }}</span>
              <span class="figure" :class="`figure--${list.tone}`">{{
                formatTenths(item.value_tenths)
              }}</span>
            </li>
          </ol>
        </div>
        <RouterLink to="/records" class="text-link" data-test="records-link">
          {{ t('overviewRecordsLink') }}
        </RouterLink>
      </section>
      <section v-if="frost" class="card stack" data-test="frost-card">
        <h2 class="section-title">{{ t('overviewFrostTitle') }}</h2>
        <table class="data-table">
          <thead>
            <tr>
              <th scope="col">{{ t('frostYear') }}</th>
              <th scope="col">{{ t('frostKindFrost') }}</th>
              <th scope="col">{{ t('frostKindHot') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in frostYears" :key="row.year">
              <th scope="row">{{ row.running ? `${row.year}*` : row.year }}</th>
              <td>{{ row.frost }}</td>
              <td>{{ row.hot }}</td>
            </tr>
          </tbody>
        </table>
        <p>{{ t('overviewFrostHint') }}</p>
        <RouterLink to="/frost" class="text-link" data-test="frost-link">
          {{ t('overviewFrostLink') }}
        </RouterLink>
      </section>
    </div>
  </div>
</template>

<style scoped>
/* 1.000 bis 1.599 px: Hauptbereich oben, die Karten darunter in ein bis zwei Spalten. */
.overview-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(22rem, 1fr));
  gap: var(--space-24);
  align-items: start;
}

.overview-main {
  grid-column: 1 / -1;
}

/*
 * 1.600 bis 2.199 px: rechts nur Aktuelles; der Überblick steht in Karten
 * nebeneinander unter den Diagrammen, damit dort keine Fläche leer bleibt.
 */
@media (min-width: 100rem) {
  .overview-grid {
    grid-template-columns: minmax(0, 1fr) 23.75rem;
    grid-template-rows: auto 1fr;
  }

  .overview-main {
    grid-column: 1;
    grid-row: 1;
  }

  .overview-current {
    grid-column: 2;
    grid-row: 1 / span 2;
  }

  .overview-facts {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(20rem, 1fr));
    align-items: start;
    grid-column: 1;
    grid-row: 2;
  }
}

/* Ab 2.200 px: vier Spalten nebeneinander, ohne Scrollen. */
@media (min-width: 137.5rem) {
  .overview-grid {
    grid-template-columns: minmax(0, 1fr) 23.75rem 23.75rem;
    grid-template-rows: auto;
  }

  .overview-current {
    grid-row: 1;
  }

  .overview-facts {
    display: flex;
    grid-column: 3;
    grid-row: 1;
  }
}

.overview-card {
  gap: var(--space-8);
}

.card-head {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: var(--space-12);
}

.card-head .section-title {
  margin: 0;
}

.year-chart {
  --chart-height: 20rem;
}

.figures {
  display: grid;
  gap: var(--space-12);
  margin: 0;
}

.figures div {
  display: flex;
  flex-direction: column;
}

.figures dt {
  font-weight: 700;
}

.figures dd {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: var(--space-12);
  margin: 0;
}

.figure {
  font-size: 1.75rem;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.figure--min {
  color: var(--color-min);
}

.figure--max {
  color: var(--color-max);
}

.list-title {
  margin: 0;
  font-size: 1.25rem;
}

.record-list {
  gap: var(--space-8);
}

.records {
  display: grid;
  gap: var(--space-8);
  margin: 0;
  padding: 0;
  list-style: none;
}

.records li {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
}
</style>
