<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { api } from '../api/client';
import type { ReadingField } from '../api/history';
import {
  fetchDayTable,
  fetchMonthTable,
  fetchYearTable,
  type DayTable,
  type MonthTable,
  type TableStatistic,
  type TableView,
  type YearTable,
} from '../api/tables';
import { readingDatesOfMonth } from '../calendar';
import ChoiceGroup from '../components/ChoiceGroup.vue';
import NumberTable from '../components/NumberTable.vue';
import PageHeader from '../components/PageHeader.vue';
import { FIELD_KEYS } from '../fields';
import {
  formatDayMonth,
  formatMeanDegrees,
  formatMonthName,
  formatMonthShort,
  roundTenths,
} from '../format';
import { t } from '../i18n';
import type { TextKey } from '../locales/de';
import { rememberedCell, type CellPosition, type GridRow } from '../table-grid';
import {
  loadTableSettings,
  saveTableSettings,
  toClipboardText,
  yearsOf,
  type TableSettings,
  type YearSpan,
} from '../table-settings';
import { berlinClock } from '../target-time';
import { useWideScreen } from '../wide-screen';

const FIRST_YEAR = 1979;
/** Am Handy drei Jahre nebeneinander (SPEC 7.6). */
const PHONE_YEARS = 3;

const router = useRouter();
const wide = useWideScreen();
const currentYear = Number(berlinClock(new Date()).date.slice(0, 4));
const settings = ref<TableSettings>(loadTableSettings());
const phoneEnd = ref(currentYear);
const table = ref<MonthTable | DayTable | YearTable | null>(null);
const failed = ref(false);
const copyState = ref<'copied' | 'failed' | null>(null);

const view = computed<TableView>(() => (wide.value ? settings.value.view : 'months'));
const range = computed(() =>
  wide.value
    ? yearsOf(settings.value.span, FIRST_YEAR, currentYear)
    : { from: Math.max(FIRST_YEAR, phoneEnd.value - PHONE_YEARS + 1), to: phoneEnd.value },
);

const STATISTIC_KEYS: Record<TableStatistic, TextKey> = {
  mean: 'tablesStatisticMean',
  median: 'tablesStatisticMedian',
  min: 'tablesStatisticMin',
  max: 'tablesStatisticMax',
};
const viewOptions = [
  { value: 'months' as const, label: t('tablesViewMonths') },
  { value: 'days' as const, label: t('tablesViewDays') },
  { value: 'years' as const, label: t('tablesViewYears') },
];
const metricOptions: { value: ReadingField; label: string }[] = [
  { value: 'current', label: t('tablesMetricCurrent') },
  { value: 'min', label: t('tablesMetricMin') },
  { value: 'max', label: t('tablesMetricMax') },
];
const statisticOptions = (Object.keys(STATISTIC_KEYS) as TableStatistic[]).map((value) => ({
  value,
  label: t(STATISTIC_KEYS[value]),
}));
const spanOptions: { value: YearSpan; label: string }[] = [
  { value: 'all', label: t('tablesSpanAll') },
  { value: 'older', label: t('tablesSpanOlder') },
  { value: 'newer', label: t('tablesSpanNewer') },
];
const colorOptions = [
  { value: 'off' as const, label: t('tablesColorsOff') },
  { value: 'on' as const, label: t('tablesColorsOn') },
];

function setting<K extends keyof TableSettings>(key: K) {
  return computed({
    get: () => settings.value[key],
    set: (value: TableSettings[K]) => {
      settings.value = { ...settings.value, [key]: value };
      saveTableSettings(settings.value);
    },
  });
}

const chosenView = setting('view');
const metric = setting('metric');
const statistic = setting('statistic');
const span = setting('span');
const colors = computed({
  get: () => (settings.value.colors ? ('on' as const) : ('off' as const)),
  set: (value: 'on' | 'off') => {
    settings.value = { ...settings.value, colors: value === 'on' };
    saveTableSettings(settings.value);
  },
});

/** Jahre aus der Antwort, damit Kopf und Zellen immer zusammenpassen. */
const years = computed(() => {
  const list: number[] = [];
  const current = table.value;
  for (let year = current?.from ?? 0; current !== null && year <= current.to; year += 1) {
    list.push(year);
  }
  return list;
});

function dayLabel(month: number, slot: number): string {
  const day = slot === 6 ? t('tablesLastDay') : `${slot * 5}.`;
  return slot === 1 ? `${formatMonthShort(month)} ${day}` : day;
}

const rows = computed<GridRow[]>(() => {
  const current = table.value;
  if (current === null || current.view === 'years') {
    return [];
  }
  if (current.view === 'days') {
    return current.rows.map((row) => ({
      key: `${row.month}-${row.slot}`,
      label: dayLabel(row.month, row.slot),
      cells: row.cells,
      total: row.total,
      usual: row.usual,
      separator: row.slot === 1 && row.month > 1,
    }));
  }
  return [
    ...current.rows.map((row) => ({
      key: String(row.month),
      label: formatMonthShort(row.month),
      cells: row.cells,
      total: row.total,
      usual: row.usual,
      separator: false,
    })),
    { key: 'year', label: t('tablesYearRow'), ...current.year_row, separator: true },
  ];
});

function degreesText(value: number | null): string {
  return value === null ? '–' : `${formatMeanDegrees(value)} °C`;
}

function rowName(row: number): string {
  const current = table.value;
  if (current?.view === 'days') {
    const day = current.rows[row];
    return day === undefined ? '' : dayLabel(day.month, day.slot);
  }
  const month = current?.view === 'months' ? current.rows[row] : undefined;
  return month === undefined ? t('tablesYearRow') : formatMonthName(month.month);
}

/** Datum eines Stichtags in einem Jahr; der Monatsletzte hängt vom Jahr ab. */
function dateOf(year: number, row: number): string {
  const current = table.value;
  const day = current?.view === 'days' ? current.rows[row] : undefined;
  return day === undefined ? '' : (readingDatesOfMonth(year, day.month)[day.slot - 1] ?? '');
}

function describe(position: CellPosition): string {
  const grid = rows.value[position.row];
  if (grid === undefined || table.value === null || table.value.view === 'years') {
    return '';
  }
  const label = rowName(position.row);
  const period = table.value.reference_period;
  if (position.col === years.value.length) {
    return t('tablesTotalLine', {
      label,
      from: String(table.value.from),
      to: String(table.value.to),
      value: degreesText(grid.total.value),
      n: String(grid.total.n),
    });
  }
  if (position.col === years.value.length + 1) {
    return t('tablesUsualLine', {
      label,
      start: String(period.start_year),
      end: String(period.end_year),
      value: degreesText(grid.usual.value),
      n: String(grid.usual.n),
    });
  }
  const cell = grid.cells[position.col];
  if (cell === undefined || cell.value === null) {
    return t('tablesCellEmpty', { label, year: String(years.value[position.col] ?? '') });
  }
  const usual = degreesText(grid.usual.value);
  if (table.value.view === 'days') {
    return t('tablesCellLineOne', {
      label: formatDayMonth(dateOf(cell.year, position.row)),
      year: String(cell.year),
      value: formatMeanDegrees(cell.value),
      usual,
    });
  }
  return t('tablesCellLine', {
    label,
    year: String(cell.year),
    statistic: t(STATISTIC_KEYS[table.value.statistic]),
    value: formatMeanDegrees(cell.value),
    n: String(cell.n),
    usual,
  });
}

/** Merkt sich die markierte Zelle, damit „Zurück“ an dieselbe Stelle führt. */
const remembered = rememberedCell;

function remember(position: CellPosition): void {
  rememberedCell.value = { view: view.value, position };
}

function openCell(position: CellPosition): void {
  const year = years.value[position.col];
  const current = table.value;
  if (year === undefined || current === null || current.view === 'years') {
    return;
  }
  if (current.view === 'days') {
    void router.push(`/day/${dateOf(year, position.row)}`);
    return;
  }
  const month = current.rows[position.row];
  void router.push(
    month === undefined
      ? `/year/${year}`
      : `/month/${year}-${String(month.month).padStart(2, '0')}`,
  );
}

function openYear(year: number): void {
  void router.push(`/year/${year}`);
}

function degrees(value: number | null): number | null {
  return value === null ? null : roundTenths(value) / 10;
}

function clipboardRows(): (string | number | null)[][] {
  const current = table.value;
  if (current?.view === 'years') {
    return [
      [
        t('tablesYearsColumn'),
        ...metricOptions.flatMap((option) =>
          statisticOptions.map((statisticOption) => `${option.label} ${statisticOption.label}`),
        ),
        t('tablesReadingsColumn'),
        t('tablesFrostColumn'),
        t('tablesHotColumn'),
      ],
      ...current.rows.map((row) => [
        row.year,
        ...metricOptions.flatMap((option) => {
          const field = row[option.value];
          return [field.mean_tenths, field.median_tenths, field.min_tenths, field.max_tenths].map(
            degrees,
          );
        }),
        row.readings,
        row.frost,
        row.hot,
      ]),
    ];
  }
  const header = current?.view === 'days' ? t('tablesDayColumn') : t('tablesMonthColumn');
  return [
    [header, ...years.value, t('tablesTotal'), t('tablesUsual')],
    ...rows.value.map((row) => [
      row.label,
      ...row.cells.map((cell) => degrees(cell.value)),
      degrees(row.total.value),
      degrees(row.usual.value),
    ]),
  ];
}

async function copy(): Promise<void> {
  try {
    await navigator.clipboard.writeText(toClipboardText(clipboardRows()));
    copyState.value = 'copied';
  } catch {
    copyState.value = 'failed';
  }
}

/** Nur die Antwort auf die letzte Anfrage zählt, wenn schnell umgeschaltet wird. */
let latest = 0;

async function load(): Promise<void> {
  latest += 1;
  const mine = latest;
  failed.value = false;
  copyState.value = null;
  table.value = null;
  const request = {
    metric: settings.value.metric,
    statistic: settings.value.statistic,
    ...range.value,
  };
  try {
    const loaded =
      view.value === 'years'
        ? await fetchYearTable(api, request)
        : view.value === 'days'
          ? await fetchDayTable(api, request)
          : await fetchMonthTable(api, request);
    if (mine === latest) {
      table.value = loaded;
    }
  } catch {
    failed.value = mine === latest;
  }
}

watch(
  () => [
    view.value,
    settings.value.metric,
    settings.value.statistic,
    range.value.from,
    range.value.to,
  ],
  () => void load(),
  { immediate: true },
);
</script>

<template>
  <div class="page page--wide tables">
    <PageHeader :title="t('tablesTitle')" back-to="/analysis" follow-history />

    <div class="switches">
      <ChoiceGroup
        v-if="wide"
        v-model="chosenView"
        :label="t('tablesViewChoice')"
        :options="viewOptions"
        name="view"
      />
      <ChoiceGroup
        v-if="view !== 'years'"
        v-model="metric"
        :label="t('tablesMetricChoice')"
        :options="metricOptions"
        name="metric"
      />
      <ChoiceGroup
        v-if="view === 'months'"
        v-model="statistic"
        :label="t('tablesStatisticChoice')"
        :options="statisticOptions"
        name="statistic"
      />
      <ChoiceGroup
        v-if="wide && view !== 'years'"
        v-model="span"
        :label="t('tablesSpanChoice')"
        :options="spanOptions"
        name="span"
      />
      <ChoiceGroup
        v-if="view !== 'years'"
        v-model="colors"
        :label="t('tablesColors')"
        :options="colorOptions"
        name="colors"
      />
      <div class="copy">
        <button type="button" class="button button--small" data-test="copy" @click="copy">
          {{ t('tablesCopy') }}
        </button>
        <!-- Ein normaler Link: Der Browser lädt die Datei mit der Anmeldung des Geräts herunter. -->
        <a class="button button--small" href="/api/v1/report" download data-test="excel">
          {{ t('tablesExcel') }}
        </a>
        <p v-if="copyState" role="status" data-test="copy-state">
          {{ copyState === 'copied' ? t('tablesCopied') : t('tablesCopyFailed') }}
        </p>
      </div>
    </div>

    <nav v-if="!wide" class="phone-nav">
      <button
        type="button"
        class="button button--small"
        :disabled="range.from <= FIRST_YEAR"
        data-test="earlier"
        @click="phoneEnd = Math.max(FIRST_YEAR + PHONE_YEARS - 1, phoneEnd - PHONE_YEARS)"
      >
        {{ t('tablesEarlier') }}
      </button>
      <button
        type="button"
        class="button button--small"
        :disabled="phoneEnd >= currentYear"
        data-test="later"
        @click="phoneEnd = Math.min(currentYear, phoneEnd + PHONE_YEARS)"
      >
        {{ t('tablesLater') }}
      </button>
    </nav>

    <p v-if="failed" class="notice" role="alert">{{ t('connectionFailed') }}</p>

    <template v-else-if="table && table.view !== 'years'">
      <NumberTable
        :key="`${table.view}-${table.from}-${table.to}`"
        :years="years"
        :running-year="table.running_year"
        :rows="rows"
        :colors="settings.colors"
        :large="wide && settings.span !== 'all'"
        :describe="describe"
        :initial-active="remembered?.view === table.view ? remembered.position : null"
        :first-header="table.view === 'days' ? t('tablesDayColumn') : t('tablesMonthColumn')"
        @active="remember"
        @open="openCell"
        @open-year="openYear"
      />
      <div class="notes">
        <p>{{ t('tablesUnit') }}. {{ t('tablesLegend') }}</p>
        <p v-if="table.running_year">
          {{ t('tablesRunning', { year: String(table.running_year) }) }}
        </p>
      </div>
    </template>

    <template v-else-if="table && table.view === 'years'">
      <div class="year-scroller">
        <table class="data-table year-list" data-test="year-list">
          <thead>
            <tr>
              <th scope="col" rowspan="2">{{ t('tablesYearsColumn') }}</th>
              <th v-for="option in metricOptions" :key="option.value" scope="colgroup" colspan="4">
                {{ t(FIELD_KEYS[option.value]) }}
              </th>
              <th scope="col" rowspan="2">{{ t('tablesReadingsColumn') }}</th>
              <th scope="col" rowspan="2">{{ t('tablesFrostColumn') }}</th>
              <th scope="col" rowspan="2">{{ t('tablesHotColumn') }}</th>
            </tr>
            <tr>
              <template v-for="option in metricOptions" :key="option.value">
                <th
                  v-for="statisticOption in statisticOptions"
                  :key="statisticOption.value"
                  scope="col"
                >
                  {{ statisticOption.label }}
                </th>
              </template>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in table.rows" :key="row.year" class="link-row">
              <th scope="row">
                <RouterLink :to="`/year/${row.year}`">
                  {{ row.year
                  }}<span v-if="row.year === table.running_year" aria-hidden="true">*</span>
                </RouterLink>
              </th>
              <template v-for="option in metricOptions" :key="option.value">
                <td
                  v-for="(value, index) in [
                    row[option.value].mean_tenths,
                    row[option.value].median_tenths,
                    row[option.value].min_tenths,
                    row[option.value].max_tenths,
                  ]"
                  :key="`${option.value}-${index}`"
                  :class="{ unreliable: !row[option.value].reliable }"
                >
                  {{ value === null ? '' : formatMeanDegrees(value) }}
                </td>
              </template>
              <td>{{ row.readings }}</td>
              <td>{{ row.frost }}</td>
              <td>{{ row.hot }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <div class="notes">
        <p>{{ t('tablesUnit') }}. {{ t('tablesYearsHint') }}</p>
        <p v-if="table.running_year">
          {{ t('tablesRunning', { year: String(table.running_year) }) }}
        </p>
      </div>
    </template>
  </div>
</template>

<style scoped>
.switches {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-16) var(--space-32);
  align-items: flex-end;
}

.copy {
  display: flex;
  align-items: center;
  gap: var(--space-12);
}

.phone-nav {
  display: flex;
  justify-content: space-between;
  gap: var(--space-8);
}

.notes {
  display: flex;
  flex-direction: column;
  gap: var(--space-8);
  max-width: 75ch;
}

.year-scroller {
  overflow: auto;
  max-height: calc(100vh - 16rem);
  background: var(--color-surface);
  border-radius: var(--radius-small);
}

.year-list {
  font-size: 1.125rem;
}

.year-list thead {
  /* Der ganze Kopf steht still und liegt über den Zeilen, die als Link positioniert sind. */
  position: sticky;
  top: 0;
  z-index: 2;
  background: var(--color-surface);
}

.year-list thead th {
  text-align: right;
}

.year-list thead th[scope='colgroup'] {
  text-align: center;
  border-bottom: 1px solid var(--color-line);
}

.year-list .unreliable {
  font-style: italic;
}
</style>
