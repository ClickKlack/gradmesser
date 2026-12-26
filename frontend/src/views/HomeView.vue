<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { api } from '../api/client';
import { fetchDueStatus, type DueStatus } from '../api/due';
import { fetchStatus, type ServerStatus } from '../api/status';
import { formatDayMonth, formatLongDate, formatTenths, formatWeekdayDayMonth } from '../format';
import { t } from '../i18n';
import { berlinClock, formatTargetTime, targetDistance, type LocalClock } from '../target-time';

const status = ref<ServerStatus | null>(null);
const unreachable = ref(false);
const due = ref<DueStatus | null>(null);
const dueFailed = ref(false);
const clock = ref<LocalClock>(berlinClock(new Date()));
let timer: ReturnType<typeof setInterval> | undefined;
let loading = false;

const open = computed(() => due.value?.open ?? null);
const distance = computed(() =>
  due.value === null ? null : targetDistance(clock.value.minutes, due.value.target_time),
);

async function loadDue(): Promise<void> {
  if (loading) {
    return;
  }
  loading = true;
  try {
    due.value = await fetchDueStatus(api);
    dueFailed.value = false;
  } catch {
    dueFailed.value = true;
  } finally {
    loading = false;
  }
}

function tick(): void {
  clock.value = berlinClock(new Date());
  // Bleibt die App über Mitternacht offen, gilt ab dann der neue Tag.
  if (due.value !== null && clock.value.date !== due.value.today) {
    void loadDue();
  }
}

function onVisible(): void {
  if (document.visibilityState === 'visible') {
    void loadDue();
  }
}

onMounted(async () => {
  timer = setInterval(tick, 1000);
  document.addEventListener('visibilitychange', onVisible);
  void loadDue();
  try {
    status.value = await fetchStatus();
  } catch {
    unreachable.value = true;
  }
});

onUnmounted(() => {
  clearInterval(timer);
  document.removeEventListener('visibilitychange', onVisible);
});
</script>

<template>
  <div class="page">
    <header class="home-header">
      <div>
        <p class="app-name">{{ t('appName') }}</p>
        <p class="app-subtitle">{{ t('appSubtitle') }}</p>
      </div>
      <RouterLink to="/settings" class="button button--small">{{ t('settingsTitle') }}</RouterLink>
    </header>

    <main v-if="due" class="stack">
      <p class="today" data-test="today">{{ formatWeekdayDayMonth(due.today) }}</p>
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
    </main>
    <p v-else-if="dueFailed" class="notice" role="alert">{{ t('connectionFailed') }}</p>

    <footer class="version">
      <p v-if="unreachable" class="notice" role="alert">{{ t('serverUnreachable') }}</p>
      <template v-else-if="status">
        <p>
          {{
            t('versionLine', { version: status.version, date: formatLongDate(status.build_date) })
          }}
        </p>
        <p class="commit">{{ status.commit }}</p>
      </template>
    </footer>
  </div>
</template>

<style scoped>
.home-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: var(--space-16);
}

.app-name {
  font-size: 1.625rem;
  font-weight: 700;
  color: var(--color-primary);
}

.app-subtitle {
  font-size: 1.25rem;
}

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
}

.commit {
  font-variant-numeric: tabular-nums;
}
</style>
