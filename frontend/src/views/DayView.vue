<script setup lang="ts">
import { updating } from '../updating';
import ConnectionFailed from '../components/ConnectionFailed.vue';
import { computed, ref, watch } from 'vue';
import { useRouter, type RouteLocationRaw } from 'vue-router';
import { api } from '../api/client';
import {
  deleteReading,
  fetchReadingDetail,
  READING_FIELDS,
  type Figure,
  type ReadingDetail,
  type ReadingField,
  type StoredReading,
  type YearRecord,
} from '../api/history';
import { nextReadingDate, previousReadingDate } from '../calendar';
import { saveDraft } from '../capture-draft';
import { yearsChartOption } from '../charts/years-chart';
import ExportBar from '../components/ExportBar.vue';
import PageHeader from '../components/PageHeader.vue';
import ChartView from '../components/ChartView.vue';
import FieldChoice from '../components/FieldChoice.vue';
import { FIELD_KEYS } from '../fields';
import {
  formatDayMonth,
  formatDegrees,
  formatLongDate,
  formatMeanDegrees,
  formatTenths,
} from '../format';
import { t } from '../i18n';
import { offlineStore } from '../offline';
import { readRecentReadings } from '../offline/recent-readings';
import { currentSession } from '../session';
import { describeDifference, stationLabel } from '../station-view';
import { berlinClock } from '../target-time';
import { createUuid } from '../uuid';
import { useWideScreen } from '../wide-screen';

const props = withDefaults(defineProps<{ date: string; embedded?: boolean }>(), {
  embedded: false,
});
const router = useRouter();
const today = berlinClock(new Date()).date;

type Notice = 'dayDeleted' | 'dayDeleteConflict' | null;

const detail = ref<ReadingDetail | null>(null);
const failed = ref(false);
/** Ohne Netz: nur die Werte vom Gerät, null = kein Wert gespeichert (SPEC 5.6). */
const offlineReading = ref<{ reading: StoredReading | null } | null>(null);
const notice = ref<Notice>(null);
const asking = ref(false);
const deleting = ref(false);
const field = ref<ReadingField>('current');
const wide = useWideScreen();

// Am Desktop gibt es nur eine Ansicht: den Stichtag neben der Monatsliste (SPEC 6.4).
watch(wide, (isWide) => {
  if (isWide && !props.embedded) {
    void router.replace({
      name: 'history',
      query: { month: props.date.slice(0, 7), day: props.date },
    });
  }
});

const COLUMN_KEYS = FIELD_KEYS;

/** Eine Zeile je Messgröße: Stationswert und Unterschied in neutralen Worten (SPEC 7.5). */
const stationLines = computed(() => {
  const station = detail.value?.station ?? null;
  if (station === null) {
    return [];
  }
  return READING_FIELDS.map((name) => {
    const entry = station[name];
    const label = t(COLUMN_KEYS[name]);
    if (entry.station_tenths === null) {
      return { name, text: t('stationDayNone', { field: label }) };
    }
    const value = formatTenths(entry.station_tenths);
    return {
      name,
      text:
        entry.difference_tenths === null
          ? t('stationDayOnly', { field: label, station: value })
          : t('stationDayLine', {
              field: label,
              station: value,
              difference: describeDifference(entry.difference_tenths),
            }),
    };
  });
});

const isAdmin = computed(() => currentSession.value?.user.role === 'admin');
const previous = computed(() => previousReadingDate(props.date));
const next = computed(() => nextReadingDate(props.date));
const year = computed(() => Number(props.date.slice(0, 4)));
const reference = computed(() => detail.value?.figures.current.reference ?? null);
const newestFirst = computed(() => [...(detail.value?.years ?? [])].reverse());

const point = ref<number | null>(null);

const chartOption = computed(() => {
  if (detail.value === null || reference.value === null) {
    return null;
  }
  const figure = detail.value.figures[field.value];
  return yearsChartOption({
    years: detail.value.years,
    field: field.value,
    year: year.value,
    meanTenths: figure.reference.mean_tenths,
    meanLabel: t('dayRowMean', {
      start: String(reference.value.start_year),
      end: String(reference.value.end_year),
    }),
    seriesName: t(COLUMN_KEYS[field.value]),
    thermometerLabel: t('chartThermometer'),
  });
});

/** Feste Zeile unter dem Diagramm mit dem angetippten Jahr (SPEC 7.4). */
const pointLine = computed(() => {
  const row = detail.value?.years.find((candidate) => candidate.year === point.value);
  return row === undefined
    ? t('chartPointHint')
    : t('dayPointLine', {
        year: String(row.year),
        value: formatTenths(row[`${field.value}_tenths`]),
      });
});

/** In „Frühere Werte“ eingebettet bleibt die Liste daneben stehen. */
function dayTarget(date: string): RouteLocationRaw {
  return props.embedded
    ? { name: 'history', query: { month: date.slice(0, 7), day: date } }
    : `/day/${date}`;
}

/** Mittel und Median sind Kommazahlen; gerundet wird erst hier (CLAUDE.md, Kapitel 5). */
function statistic(value: number | null): string {
  return formatMeanDegrees(value);
}

interface Cell {
  value: string;
  years?: string;
}

function record(value: YearRecord | null): Cell {
  return value === null
    ? { value: '–' }
    : { value: formatDegrees(value.tenths), years: value.years.join(', ') };
}

function rank(figure: Figure): string {
  return figure.rank === null
    ? '–'
    : t('dayRankValue', { rank: String(figure.rank.warm), n: String(figure.rank.n) });
}

function usualRange(p10: number | null, p90: number | null): string {
  return p10 === null || p90 === null
    ? '–'
    : t('dayUsualRange', { p10: formatMeanDegrees(p10), p90: formatMeanDegrees(p90) });
}

const compareRows = computed(() => {
  const figures = detail.value?.figures;
  const span = reference.value;
  if (figures === undefined || span === null) {
    return [];
  }
  const range = { start: String(span.start_year), end: String(span.end_year) };
  const row = (label: string, cell: (figure: Figure) => Cell | string) => ({
    label,
    cells: READING_FIELDS.map((name) => {
      const content = cell(figures[name]);
      return typeof content === 'string' ? { value: content } : content;
    }),
  });
  return [
    row(t('dayRowValue'), (figure) => formatDegrees(figure.value)),
    row(t('dayRowPrevious'), (figure) => formatDegrees(figure.previous_year)),
    row(t('dayRowMean', range), (figure) => statistic(figure.reference.mean_tenths)),
    row(t('dayRowMedian', range), (figure) => statistic(figure.reference.median_tenths)),
    row(t('dayRowUsualRange', range), (figure) =>
      usualRange(figure.reference.p10_tenths, figure.reference.p90_tenths),
    ),
    row(t('dayRowReferenceN'), (figure) => String(figure.reference.n)),
    row(t('dayRowRank'), rank),
    row(t('dayRowWarmest'), (figure) => record(figure.warmest)),
    row(t('dayRowColdest'), (figure) => record(figure.coldest)),
  ];
});

/** Die letzten 24 Monate liegen auf dem Gerät; Vergleiche rechnet nur der Server. */
async function loadOffline(): Promise<void> {
  const cached = await readRecentReadings(offlineStore, props.date, props.date).catch(() => null);
  if (cached === null) {
    failed.value = true;
    return;
  }
  offlineReading.value = { reading: cached[0] ?? null };
}

let latest = 0;

async function load(): Promise<void> {
  latest += 1;
  const mine = latest;
  failed.value = false;
  offlineReading.value = null;
  try {
    const loaded = await fetchReadingDetail(api, props.date);
    if (mine === latest) {
      detail.value = loaded;
    }
  } catch {
    if (mine === latest) {
      detail.value = null;
      await loadOffline();
    }
  }
}

/** Ändern mit derselben Eingabemaske (SPEC 5.5): Start auf der Kontrollseite. */
async function change(): Promise<void> {
  const reading = detail.value?.reading;
  if (reading) {
    saveDraft({
      readingDate: props.date,
      step: 'review',
      readOn: reading.read_on,
      readingTime: reading.reading_time,
      current: reading.current_tenths,
      min: reading.min_tenths,
      max: reading.max_tenths,
      clientUuid: createUuid(),
      version: reading.version,
    });
  }
  await router.push({ path: `/capture/${props.date}`, query: { from: 'day' } });
}

async function remove(): Promise<void> {
  const reading = detail.value?.reading;
  if (!reading) {
    return;
  }
  deleting.value = true;
  try {
    const outcome = await deleteReading(api, props.date, reading.version);
    notice.value = outcome.kind === 'conflict' ? 'dayDeleteConflict' : 'dayDeleted';
    asking.value = false;
    await load();
  } catch {
    failed.value = true;
  } finally {
    deleting.value = false;
  }
}

watch(
  () => props.date,
  () => {
    notice.value = null;
    asking.value = false;
    detail.value = null;
    void load();
  },
  { immediate: true },
);
</script>

<template>
  <div class="day" :class="{ page: !embedded, 'page--wide': !embedded }">
    <PageHeader
      v-if="!embedded"
      :title="formatLongDate(date)"
      :back-to="`/history?month=${date.slice(0, 7)}`"
      follow-history
    />
    <h2 v-else class="day-title">{{ formatLongDate(date) }}</h2>

    <nav class="day-nav">
      <RouterLink
        :to="dayTarget(previous)"
        :replace="embedded"
        class="button button--small"
        data-test="earlier"
      >
        {{ t('dayEarlier') }}
      </RouterLink>
      <RouterLink
        v-if="next <= today"
        :to="dayTarget(next)"
        :replace="embedded"
        class="button button--small"
        data-test="later"
      >
        {{ t('dayLater') }}
      </RouterLink>
    </nav>

    <nav class="day-nav">
      <RouterLink
        :to="`/month/${date.slice(0, 7)}`"
        class="button button--small"
        data-test="open-month"
      >
        {{ t('openMonth') }}
      </RouterLink>
      <RouterLink :to="`/year/${year}`" class="button button--small" data-test="open-year">
        {{ t('openYear', { year: String(year) }) }}
      </RouterLink>
    </nav>

    <p v-if="notice" class="notice" role="status" data-test="notice">{{ t(notice) }}</p>
    <ConnectionFailed v-if="failed" />

    <section v-if="offlineReading" class="card stack" data-test="offline">
      <p v-if="!updating" class="notice" role="status">{{ t('dayOffline') }}</p>
      <template v-if="offlineReading.reading">
        <dl class="values">
          <div v-for="name in READING_FIELDS" :key="name">
            <dt>{{ t(COLUMN_KEYS[name]) }}</dt>
            <dd :class="`value value--${name}`">
              {{ formatTenths(offlineReading.reading[`${name}_tenths`]) }}
            </dd>
          </div>
        </dl>
        <p v-if="offlineReading.reading.read_on && offlineReading.reading.reading_time">
          {{
            t('dayReadAt', {
              date: formatDayMonth(offlineReading.reading.read_on),
              time: offlineReading.reading.reading_time,
            })
          }}
        </p>
        <p v-if="offlineReading.reading.note">
          {{ t('dayNote', { note: offlineReading.reading.note }) }}
        </p>
      </template>
      <p v-else>{{ t('dayEmpty') }}</p>
    </section>

    <div v-if="detail" class="day-grid">
      <div class="stack day-main">
        <section class="card stack" data-test="reading">
          <template v-if="detail.reading">
            <dl class="values">
              <div v-for="name in READING_FIELDS" :key="name">
                <dt>{{ t(COLUMN_KEYS[name]) }}</dt>
                <dd :class="`value value--${name}`">
                  {{ formatTenths(detail.reading[`${name}_tenths`]) }}
                </dd>
              </div>
            </dl>
            <p v-if="detail.reading.read_on && detail.reading.reading_time" data-test="read-at">
              {{
                t('dayReadAt', {
                  date: formatDayMonth(detail.reading.read_on),
                  time: detail.reading.reading_time,
                })
              }}
            </p>
            <p v-else data-test="read-at">{{ t('dayReadUnknown') }}</p>
            <p data-test="period">
              {{
                t('dayPeriod', {
                  start: formatDayMonth(detail.period.start),
                  end: formatDayMonth(detail.period.end),
                })
              }}
            </p>
            <p v-if="detail.period.previous_missing" class="notice" data-test="previous-missing">
              {{ t('dayPreviousMissing') }}
            </p>
            <p v-if="detail.reading.note" data-test="note">
              {{ t('dayNote', { note: detail.reading.note }) }}
            </p>
            <div class="actions">
              <button type="button" class="button button--primary" @click="change">
                {{ t('dayChange') }}
              </button>
              <template v-if="isAdmin">
                <button
                  v-if="!asking"
                  type="button"
                  class="button button--secondary"
                  data-test="delete"
                  @click="asking = true"
                >
                  {{ t('dayDelete') }}
                </button>
                <div v-else class="stack" data-test="delete-question">
                  <p>{{ t('dayDeleteQuestion', { date: formatLongDate(date) }) }}</p>
                  <button
                    type="button"
                    class="button button--primary"
                    :disabled="deleting"
                    @click="remove"
                  >
                    {{ t('dayDeleteConfirm') }}
                  </button>
                  <button type="button" class="button button--secondary" @click="asking = false">
                    {{ t('dayCancel') }}
                  </button>
                </div>
              </template>
            </div>
          </template>
          <template v-else>
            <p data-test="empty">{{ t('dayEmpty') }}</p>
            <button
              v-if="date <= today"
              type="button"
              class="button button--primary"
              @click="change"
            >
              {{ t('dayEnter') }}
            </button>
          </template>
        </section>

        <section v-if="detail.station" class="card stack" data-test="station">
          <h2 class="section-title">{{ stationLabel(detail.station) }}</h2>
          <p v-for="line in stationLines" :key="line.name" :data-test="`station-${line.name}`">
            {{ line.text }}
          </p>
          <div class="chart-notes">
            <p>{{ t('stationHelp') }}</p>
            <p class="chart-source" data-export-source>{{ t('stationComparisonSource') }}</p>
          </div>
        </section>

        <section class="card stack">
          <h2 class="section-title">{{ t('dayCompareTitle') }}</h2>
          <div class="table-scroll">
            <table class="data-table" data-test="figures">
              <thead>
                <tr>
                  <th scope="col">
                    <span class="visually-hidden">{{ t('dayMetricColumn') }}</span>
                  </th>
                  <th v-for="name in READING_FIELDS" :key="name" scope="col">
                    {{ t(COLUMN_KEYS[name]) }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in compareRows" :key="row.label">
                  <th scope="row">{{ row.label }}</th>
                  <td v-for="(cell, index) in row.cells" :key="index">
                    {{ cell.value }}
                    <span v-if="cell.years" class="record-years">{{ cell.years }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <p class="unit-note">{{ t('unitNote') }}</p>
        </section>
      </div>

      <section v-if="detail.years.length > 0" class="card stack day-course" data-test="course">
        <h2 class="section-title">{{ t('dayCourseTitle') }}</h2>
        <FieldChoice v-model="field" />
        <div class="course">
          <div>
            <ChartView
              v-if="chartOption"
              downloadable
              :option="chartOption"
              :label="
                t('dayChartLabel', { field: t(COLUMN_KEYS[field]), date: formatDayMonth(date) })
              "
              @point="point = $event"
            />
            <p class="chart-point" aria-live="polite" data-test="point">{{ pointLine }}</p>
          </div>
          <div class="years-scroll">
            <table class="data-table" data-test="years">
              <thead>
                <tr>
                  <th scope="col">{{ t('dayYearColumn') }}</th>
                  <th v-for="name in READING_FIELDS" :key="name" scope="col">
                    {{ t(COLUMN_KEYS[name]) }}
                  </th>
                  <th scope="col" data-export="skip">
                    <span class="visually-hidden">{{ t('dayOpen') }}</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="row in newestFirst"
                  :key="row.year"
                  class="link-row"
                  :class="{ 'is-selected': row.year === year }"
                >
                  <th scope="row">
                    <RouterLink :to="dayTarget(row.reading_date)" :replace="embedded">
                      {{ row.year }}
                    </RouterLink>
                  </th>
                  <td>{{ formatDegrees(row.current_tenths) }}</td>
                  <td>{{ formatDegrees(row.min_tenths) }}</td>
                  <td>{{ formatDegrees(row.max_tenths) }}</td>
                  <td class="row-chevron" aria-hidden="true">›</td>
                </tr>
              </tbody>
            </table>
          </div>
          <p class="unit-note">{{ t('unitNote') }}</p>
        </div>
      </section>
    </div>
    <ExportBar v-if="!embedded" />
  </div>
</template>

<style scoped>
/* Container statt Fensterbreite: A1 steht allein oder neben der Liste. */
.day {
  container: day / inline-size;
  display: flex;
  flex-direction: column;
  gap: var(--space-24);
}

.day-title {
  margin: 0;
  font-size: 2rem;
}

.day-nav {
  display: flex;
  justify-content: space-between;
  gap: var(--space-8);
  flex-wrap: wrap;
}

.day-grid {
  display: flex;
  flex-direction: column;
  gap: var(--space-24);
}

/* Werte und Vergleich nebeneinander nur, wenn jeder mindestens 32rem bekommt. */
.day-main {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 32rem), 1fr));
  align-items: start;
  gap: var(--space-24);
}

.day-grid > *,
.day-main > * {
  min-width: 0;
}

.table-scroll {
  overflow-x: auto;
}

.day-course {
  container: course / inline-size;
}

.actions {
  display: flex;
  flex-direction: column;
  gap: var(--space-12);
}

.values {
  display: grid;
  gap: var(--space-8);
  margin: 0;
}

.values div {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  gap: var(--space-16);
}

.values dd {
  margin: 0;
}

.value {
  font-size: 2.5rem;
  font-weight: 700;
  line-height: 1.1;
  font-variant-numeric: tabular-nums;
}

.value--current {
  color: var(--color-primary);
}

.value--min {
  color: var(--color-min);
}

.value--max {
  color: var(--color-max);
}

.record-years {
  display: block;
  font-size: 1.125rem;
}

.years-scroll {
  max-height: 28rem;
  overflow-y: auto;
}

/*
 * Breit: alle drei nebeneinander, der Verlauf bekommt den Rest (SPEC 6.4).
 * Erst ab 120rem, damit links 2 × 32rem plus Abstand Platz haben; darunter
 * steht der Verlauf in voller Breite unter Werten und Vergleich.
 */
@container day (min-width: 120rem) {
  .day-grid {
    display: grid;
    grid-template-columns: minmax(66rem, 1fr) minmax(0, 1.6fr);
    align-items: start;
  }
}

@container course (min-width: 44rem) {
  .course {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(20rem, 24rem);
    gap: var(--space-24);
    align-items: start;
  }

  .course .unit-note {
    grid-column: 2;
  }

  .course {
    --chart-height: 26rem;
  }
}
</style>
