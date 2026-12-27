<script setup lang="ts">
import { updating } from '../updating';
import ConnectionFailed from '../components/ConnectionFailed.vue';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter, type RouteLocationRaw } from 'vue-router';
import { api } from '../api/client';
import { fetchReadings, type StoredReading } from '../api/history';
import { readingDatesOfMonth, shiftMonth } from '../calendar';
import ExportBar from '../components/ExportBar.vue';
import PageHeader from '../components/PageHeader.vue';
import { formatDayMonth, formatDegrees } from '../format';
import { t } from '../i18n';
import { offlineStore } from '../offline';
import { hasRecentReadings, readRecentReadings } from '../offline/recent-readings';
import { berlinClock } from '../target-time';
import { useWideScreen } from '../wide-screen';
import DayView from './DayView.vue';

/** Erster Monat der Aufzeichnungen (SPEC 1). */
const FIRST_MONTH = '1979-01';
const MONTH = /^\d{4}-(0[1-9]|1[0-2])$/;
const DATE = /^\d{4}-\d{2}-\d{2}$/;

const route = useRoute();
const router = useRouter();
const wide = useWideScreen();
const today = berlinClock(new Date()).date;
const thisMonth = today.slice(0, 7);
const firstYear = Number(FIRST_MONTH.slice(0, 4));
const years = Array.from(
  { length: Number(thisMonth.slice(0, 4)) - firstYear + 1 },
  (_, index) => Number(thisMonth.slice(0, 4)) - index,
);
const monthNames = Array.from({ length: 12 }, (_, index) =>
  new Intl.DateTimeFormat('de-DE', { month: 'long', timeZone: 'UTC' }).format(
    new Date(Date.UTC(2000, index, 1)),
  ),
);

function clamp(month: string): string {
  if (month < FIRST_MONTH) {
    return FIRST_MONTH;
  }
  return month > thisMonth ? thisMonth : month;
}

function monthOf(year: number, month: number): string {
  return `${year}-${String(month).padStart(2, '0')}`;
}

const month = computed(() => {
  const query = route.query.month;
  return typeof query === 'string' && MONTH.test(query) ? clamp(query) : thisMonth;
});
const year = computed(() => Number(month.value.slice(0, 4)));
const monthNumber = computed(() => Number(month.value.slice(5, 7)));
const readings = ref<StoredReading[] | null>(null);
const failed = ref(false);
/** Ohne Netz: gezeigt wird der Stand auf dem Gerät, oder er reicht nicht so weit zurück. */
const offlineState = ref<'copy' | 'outside' | null>(null);

const monthTitle = computed(() => `${monthNames[monthNumber.value - 1]} ${year.value}`);

/** Stichtage des Monats bis heute; künftige gibt es noch nicht. */
const rows = computed(() => {
  const byDate = new Map((readings.value ?? []).map((reading) => [reading.reading_date, reading]));
  return readingDatesOfMonth(year.value, monthNumber.value)
    .filter((date) => date <= today)
    .map((date) => ({ date, reading: byDate.get(date) ?? null }));
});

/** Am Desktop steht rechts ein Stichtag: der gewählte oder der letzte mit Wert. */
const selected = computed(() => {
  const query = route.query.day;
  if (
    typeof query === 'string' &&
    DATE.test(query) &&
    rows.value.some((row) => row.date === query)
  ) {
    return query;
  }
  const withValue = rows.value.filter((row) => row.reading !== null);
  return (withValue.at(-1) ?? rows.value.at(-1))?.date ?? null;
});

function dayTarget(date: string): RouteLocationRaw {
  return wide.value
    ? { name: 'history', query: { month: month.value, day: date } }
    : `/day/${date}`;
}

/** Ohne Netz die letzten 24 Monate vom Gerät (SPEC 5.6). */
async function loadOffline(from: string, to: string): Promise<void> {
  try {
    const cached = await readRecentReadings(offlineStore, from, to);
    if (cached !== null) {
      readings.value = cached;
      offlineState.value = 'copy';
      return;
    }
    offlineState.value = (await hasRecentReadings(offlineStore)) ? 'outside' : null;
  } catch {
    offlineState.value = null;
  }
  failed.value = offlineState.value === null;
}

let latest = 0;

async function load(): Promise<void> {
  latest += 1;
  const mine = latest;
  const dates = readingDatesOfMonth(year.value, monthNumber.value);
  const from = dates[0] ?? '';
  const to = dates[dates.length - 1] ?? '';
  readings.value = null;
  failed.value = false;
  offlineState.value = null;
  try {
    const loaded = await fetchReadings(api, from, to);
    if (mine === latest) {
      readings.value = loaded;
    }
  } catch {
    if (mine === latest) {
      await loadOffline(from, to);
    }
  }
}

function show(target: string): void {
  // replace: „Zurück“ soll nicht jeden geblätterten Monat einzeln durchlaufen.
  void router.replace({ name: 'history', query: { month: clamp(target) } });
}

function pickMonth(event: Event): void {
  show(monthOf(year.value, Number((event.target as HTMLSelectElement).value)));
}

function pickYear(event: Event): void {
  show(monthOf(Number((event.target as HTMLSelectElement).value), monthNumber.value));
}

watch(month, () => void load(), { immediate: true });
</script>

<template>
  <div class="page page--wide">
    <PageHeader :title="t('historyTitle')" back-to="/" follow-history />

    <div class="history-layout" :class="{ 'history-layout--split': wide }">
      <section class="stack history-list">
        <nav class="month-nav">
          <button
            type="button"
            class="button button--small"
            :disabled="month <= FIRST_MONTH"
            @click="show(shiftMonth(month, -1))"
          >
            {{ t('historyEarlier') }}
          </button>
          <h2 class="month-title" data-test="month-title">{{ monthTitle }}</h2>
          <button
            type="button"
            class="button button--small"
            :disabled="month >= thisMonth"
            @click="show(shiftMonth(month, 1))"
          >
            {{ t('historyLater') }}
          </button>
        </nav>

        <div class="month-jump">
          <label>
            <span class="visually-hidden">{{ t('historyMonthLabel') }}</span>
            <select class="select" :value="monthNumber" data-test="pick-month" @change="pickMonth">
              <option v-for="(name, index) in monthNames" :key="name" :value="index + 1">
                {{ name }}
              </option>
            </select>
          </label>
          <label>
            <span class="visually-hidden">{{ t('historyYearLabel') }}</span>
            <select class="select" :value="year" data-test="pick-year" @change="pickYear">
              <option v-for="option in years" :key="option" :value="option">{{ option }}</option>
            </select>
          </label>
        </div>

        <nav class="month-open">
          <RouterLink :to="`/month/${month}`" class="button button--small" data-test="open-month">
            {{ t('openMonth') }}
          </RouterLink>
          <RouterLink :to="`/year/${year}`" class="button button--small" data-test="open-year">
            {{ t('openYear', { year: String(year) }) }}
          </RouterLink>
        </nav>

        <ConnectionFailed v-if="failed" />
        <p
          v-else-if="offlineState === 'outside' && !updating"
          class="notice"
          role="status"
          data-test="offline"
        >
          {{ t('historyOfflineOutside') }}
        </p>
        <p
          v-if="offlineState === 'copy' && !updating"
          class="notice"
          role="status"
          data-test="offline"
        >
          {{ t('historyOfflineCopy') }}
        </p>
        <div v-if="!failed && readings" class="card">
          <table class="data-table">
            <thead>
              <tr>
                <th scope="col">{{ t('historyDateColumn') }}</th>
                <th scope="col">{{ t('columnCurrent') }}</th>
                <th scope="col">{{ t('columnMin') }}</th>
                <th scope="col">{{ t('columnMax') }}</th>
                <th scope="col" data-export="skip">
                  <span class="visually-hidden">{{ t('dayOpen') }}</span>
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="row in rows"
                :key="row.date"
                class="link-row"
                :class="{ 'is-selected': wide && row.date === selected }"
                data-test="history-row"
              >
                <th scope="row">
                  <RouterLink
                    :to="dayTarget(row.date)"
                    :replace="wide"
                    :aria-current="wide && row.date === selected ? 'true' : undefined"
                  >
                    {{ formatDayMonth(row.date) }}
                  </RouterLink>
                </th>
                <td class="value--current">
                  {{ formatDegrees(row.reading?.current_tenths ?? null) }}
                </td>
                <td class="value--min">{{ formatDegrees(row.reading?.min_tenths ?? null) }}</td>
                <td class="value--max">{{ formatDegrees(row.reading?.max_tenths ?? null) }}</td>
                <td class="row-chevron" aria-hidden="true">›</td>
              </tr>
            </tbody>
          </table>
          <p class="unit-note">{{ t('unitNote') }}</p>
        </div>
        <p v-if="readings && readings.length === 0" data-test="empty">{{ t('historyEmpty') }}</p>
      </section>

      <section v-if="wide && selected" class="history-detail" data-test="detail">
        <DayView :date="selected" embedded />
      </section>
    </div>
    <ExportBar />
  </div>
</template>

<style scoped>
.history-layout {
  display: flex;
  flex-direction: column;
  gap: var(--space-24);
}

.history-layout--split {
  display: grid;
  grid-template-columns: minmax(26rem, 32rem) minmax(0, 1fr);
  align-items: start;
}

.month-nav {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-8);
}

.month-title {
  margin: 0;
  font-size: 1.5rem;
  text-align: center;
}

.month-jump {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--space-8);
}

.month-open {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--space-8);
}

.month-jump .select {
  width: 100%;
}

.unit-note {
  margin-top: var(--space-12);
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
</style>
