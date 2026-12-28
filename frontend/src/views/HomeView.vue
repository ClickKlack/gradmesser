<script setup lang="ts">
import { updating } from '../updating';
import ConnectionFailed from '../components/ConnectionFailed.vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { ApiError, api } from '../api/client';
import { fetchCurrentWeather, type CurrentWeather } from '../api/current-weather';
import { fetchDueStatus, type DueStatus } from '../api/due';
import { fetchRanges } from '../api/ranges';
import { fetchStatus, type ServerStatus } from '../api/status';
import CurrentWeatherCard from '../components/CurrentWeatherCard.vue';
import ReminderOffer from '../components/ReminderOffer.vue';
import DesktopOverview from '../components/DesktopOverview.vue';
import NavIcon from '../components/NavIcon.vue';
import { deriveDue, type HomeStatus } from '../due-local';
import { formatDayMonth, formatLongDate, formatTenths, formatWeekdayDayMonth } from '../format';
import { t } from '../i18n';
import { offlineStore, syncer } from '../offline';
import { cacheDue, cacheRanges, readCachedDue } from '../offline/due-cache';
import { refreshRecentReadings } from '../offline/recent-readings';
import type { QueuedReading } from '../offline/store';
import { berlinClock, formatTargetTime, targetDistance, type LocalClock } from '../target-time';
import { useWideScreen } from '../wide-screen';

// Am Desktop ist die Startseite die Übersicht (SPEC 6.4); der Ablesestatus steht dort unter „Aktuelles“.
const wide = useWideScreen();
const status = ref<ServerStatus | null>(null);
const unreachable = ref(false);
const base = ref<DueStatus | null>(null);
const offline = ref(false);
const queue = ref<QueuedReading[]>([]);
const dueFailed = ref(false);
const clock = ref<LocalClock>(berlinClock(new Date()));
const currentWeather = ref<CurrentWeather | null>(null);
let timer: ReturnType<typeof setInterval> | undefined;
let unsubscribe: (() => void) | undefined;
let loading = false;

// Mit Netz und leerer Warteschlange gilt der Stand des Servers. Sonst wird auf dem
// Gerät gerechnet, ohne Netz mit der Uhr des Geräts.
const due = computed<HomeStatus | null>(() => {
  if (base.value === null) {
    return null;
  }
  if (!offline.value && queue.value.length === 0) {
    return { ...base.value, lastReadingPending: false };
  }
  return deriveDue(base.value, offline.value ? clock.value.date : base.value.today, queue.value);
});
const open = computed(() => due.value?.open ?? null);
const distance = computed(() =>
  due.value === null ? null : targetDistance(clock.value.minutes, due.value.target_time),
);
const pendingCount = computed(
  () => queue.value.filter((entry) => entry.state.kind === 'pending').length,
);
// Steht oben schon ein Hinweis zur Verbindung, wiederholt ihn die Fußzeile nicht.
const connectionNoticeShown = computed(() => offline.value || dueFailed.value);
const toCheck = computed(() => queue.value.filter((entry) => entry.state.kind !== 'pending'));

async function loadQueue(): Promise<void> {
  try {
    queue.value = await offlineStore.all();
  } catch {
    queue.value = [];
  }
}

async function loadFromCache(): Promise<void> {
  const cached = await readCachedDue(offlineStore).catch(() => null);
  if (cached === null) {
    dueFailed.value = true;
    return;
  }
  base.value = cached;
  offline.value = true;
  dueFailed.value = false;
}

async function loadDue(): Promise<void> {
  if (loading) {
    return;
  }
  loading = true;
  try {
    const fresh = await fetchDueStatus(api);
    base.value = fresh;
    offline.value = false;
    dueFailed.value = false;
    void cacheDue(offlineStore, fresh).catch(() => undefined);
  } catch (error) {
    // Ein abgemeldetes Gerät führt der Handler zur Kopplung, der alte Stand hilft da nicht.
    if (!(error instanceof ApiError && error.status === 401)) {
      await loadFromCache();
    }
  } finally {
    loading = false;
  }
  await loadQueue();
}

async function refreshRanges(): Promise<void> {
  try {
    await cacheRanges(offlineStore, await fetchRanges(api));
  } catch {
    // Ohne frische Spannen prüft die Erfassung mit den zuletzt gespeicherten.
  }
}

/** Die letzten 24 Monate für „Frühere Werte“ ohne Netz (SPEC 5.6). */
async function refreshRecent(): Promise<void> {
  try {
    await refreshRecentReadings(api, offlineStore, berlinClock(new Date()).date);
  } catch {
    // Ohne Netz bleibt der zuletzt gespeicherte Stand.
  }
}

async function loadStatus(): Promise<void> {
  try {
    status.value = await fetchStatus();
    unreachable.value = false;
  } catch {
    unreachable.value = true;
  }
}

/** Ohne Netz oder bei einem Fehler fehlt der Block; veraltete Werte zeigt er nicht. */
async function loadCurrentWeather(): Promise<void> {
  try {
    currentWeather.value = await fetchCurrentWeather(api);
  } catch {
    currentWeather.value = null;
  }
}

/** Alles neu laden, was vom Server kommt, etwa wenn das Netz zurück ist. */
function refresh(): void {
  void loadDue();
  void loadStatus();
  void loadCurrentWeather();
}

function tick(): void {
  clock.value = berlinClock(new Date());
  // Bleibt die App über Mitternacht offen, gilt ab dann der neue Tag.
  if (base.value !== null && !offline.value && clock.value.date !== base.value.today) {
    void loadDue();
  }
}

function onVisible(): void {
  if (document.visibilityState === 'visible') {
    void syncer.run();
    refresh();
  }
}

onMounted(() => {
  timer = setInterval(tick, 1000);
  document.addEventListener('visibilitychange', onVisible);
  window.addEventListener('online', refresh);
  window.addEventListener('online', refreshRecent);
  // Nach jeder Übertragung neu laden: Der Server kennt dann den neuen Stand.
  unsubscribe = syncer.subscribe(() => void loadDue());
  void refreshRanges();
  void refreshRecent();
  refresh();
});

onUnmounted(() => {
  clearInterval(timer);
  unsubscribe?.();
  document.removeEventListener('visibilitychange', onVisible);
  window.removeEventListener('online', refresh);
  window.removeEventListener('online', refreshRecent);
});
</script>

<template>
  <div class="page" :class="{ 'page--wide': wide }">
    <component
      :is="wide ? DesktopOverview : 'div'"
      class="home-current"
      v-bind="wide ? { weather: currentWeather } : {}"
    >
      <main v-if="due" class="stack">
        <p class="today" data-test="today">{{ formatWeekdayDayMonth(due.today) }}</p>
        <p v-if="offline && !updating" class="notice" role="status" data-test="offline">
          {{ t('homeOffline') }}
        </p>
        <p v-if="pendingCount > 0" class="notice" role="status" data-test="pending">
          {{
            pendingCount === 1
              ? t('homePendingOne')
              : t('homePendingMany', { count: String(pendingCount) })
          }}
        </p>
        <section v-if="toCheck.length > 0" class="card stack" data-test="to-check">
          <h2 class="section-title">{{ t('homeCheckTitle') }}</h2>
          <div v-for="entry in toCheck" :key="entry.readingDate" class="missed-row">
            <span>{{ t('homeCheckEntry', { date: formatDayMonth(entry.readingDate) }) }}</span>
            <RouterLink :to="`/capture/${entry.readingDate}`" class="button button--small">
              {{ t('homeCheckOpen') }}
            </RouterLink>
          </div>
        </section>
        <template v-if="open?.state === 'today'">
          <section class="card stack" data-test="due-today">
            <h1 class="home-title">{{ t('homeDueToday') }}</h1>
            <p class="clock" aria-live="off">
              <span>{{ t('homeNow', { time: clock.time }) }}</span>
              <span v-if="distance">{{ t(distance.key, distance.values) }}</span>
            </p>
          </section>
          <RouterLink :to="`/capture/${open.reading_date}`" class="button button--primary">
            {{ t('homeEnterValues') }}
          </RouterLink>
        </template>

        <template v-else-if="open?.state === 'late'">
          <section class="card stack" data-test="late">
            <h1 class="home-title">
              {{ t('homeOverdue', { date: formatDayMonth(open.reading_date) }) }}
            </h1>
            <p>{{ t('homeLateUntil', { date: formatWeekdayDayMonth(open.window_end) }) }}</p>
          </section>
          <RouterLink :to="`/capture/${open.reading_date}`" class="button button--primary">
            {{ t('homeCatchUp') }}
          </RouterLink>
        </template>

        <template v-else-if="open?.state === 'early'">
          <section class="card stack" data-test="early">
            <h1 class="home-title">{{ t('homeEarlyTitle') }}</h1>
            <p>
              {{
                t('homeNext', {
                  date: formatWeekdayDayMonth(open.reading_date),
                  target: formatTargetTime(due.target_time),
                })
              }}
            </p>
          </section>
          <RouterLink :to="`/capture/${open.reading_date}`" class="button button--primary">
            {{ t('homeEnterEarly', { date: formatDayMonth(open.reading_date) }) }}
          </RouterLink>
        </template>

        <template v-else>
          <section class="card stack" data-test="all-done">
            <h1 class="home-title">{{ t('homeAllDone') }}</h1>
            <p>
              {{
                t('homeNext', {
                  date: formatWeekdayDayMonth(due.next),
                  target: formatTargetTime(due.target_time),
                })
              }}
            </p>
          </section>
          <RouterLink
            v-if="due.last_reading"
            :to="`/day/${due.last_reading.reading_date}`"
            class="button button--primary"
            data-test="last-values"
          >
            {{ t('homeLastValues') }}
          </RouterLink>
        </template>

        <section v-if="due.missed.length > 0" class="card stack" data-test="missed">
          <h2 class="section-title">{{ t('homeMissedTitle') }}</h2>
          <div v-for="date in due.missed" :key="date" class="missed-row">
            <span>{{ formatDayMonth(date) }}</span>
            <RouterLink :to="`/capture/${date}`" class="button button--small">
              {{ t('homeFromPaper') }}
            </RouterLink>
          </div>
        </section>

        <section v-if="due.last_reading" class="card stack" data-test="last-reading">
          <p>
            {{
              due.last_reading.reading_time && due.last_reading.read_on
                ? t('homeLastReadingWithTime', {
                    date: formatDayMonth(due.last_reading.reading_date),
                    readOn: formatDayMonth(due.last_reading.read_on),
                    time: due.last_reading.reading_time,
                  })
                : t('homeLastReading', { date: formatDayMonth(due.last_reading.reading_date) })
            }}
          </p>
          <p v-if="due.lastReadingPending" data-test="last-pending">
            {{ t('homeLastReadingPending') }}
          </p>
          <dl class="values">
            <div>
              <dt>{{ t('readingCurrent') }}</dt>
              <dd class="value value--current">
                {{ formatTenths(due.last_reading.current_tenths) }}
              </dd>
            </div>
            <div>
              <dt>{{ t('readingMin') }}</dt>
              <dd class="value value--min">{{ formatTenths(due.last_reading.min_tenths) }}</dd>
            </div>
            <div>
              <dt>{{ t('readingMax') }}</dt>
              <dd class="value value--max">{{ formatTenths(due.last_reading.max_tenths) }}</dd>
            </div>
          </dl>
        </section>

        <!-- Am Desktop steht das Wetter im Überblick der Übersicht. -->
        <CurrentWeatherCard v-if="currentWeather && !wide" :weather="currentWeather" />

        <!-- Am Desktop führt die Navigation links dorthin. -->
        <template v-if="!wide">
          <RouterLink to="/history" class="button button--secondary" data-test="history">
            <NavIcon name="history" />
            {{ t('homeHistory') }}
          </RouterLink>
          <RouterLink to="/analysis" class="button button--secondary" data-test="analysis">
            <NavIcon name="analysis" />
            {{ t('homeAnalysis') }}
          </RouterLink>
        </template>
        <ReminderOffer />
      </main>
      <ConnectionFailed v-else-if="dueFailed" />
    </component>

    <footer class="version">
      <p v-if="unreachable && !connectionNoticeShown && !updating" class="notice" role="alert">
        {{ t('serverUnreachable') }}
      </p>
      <!-- Am Desktop steht die Version unten in der Navigation. -->
      <template v-else-if="status && !wide">
        <p>
          {{
            t('versionLine', { version: status.version, date: formatLongDate(status.build_date) })
          }}
        </p>
      </template>
    </footer>
  </div>
</template>

<style scoped>
.home-title {
  margin: 0;
  font-size: 2.75rem;
  font-weight: 700;
  line-height: 1.1;
}

.clock {
  display: flex;
  flex-direction: column;
  font-variant-numeric: tabular-nums;
}

.today {
  font-size: 1.5rem;
  font-weight: 700;
}

.missed-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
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

.version {
  margin-top: auto;
  text-align: center;
}

/* Beiwerk: so klein, wie der Styleguide für Beschriftungen erlaubt (18 px); das Commit-Kürzel steht auf der Über-Seite. */
.version p {
  font-size: 1.125rem;
}
</style>
