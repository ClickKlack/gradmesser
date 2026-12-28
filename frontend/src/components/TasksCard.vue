<script setup lang="ts">
import ConnectionFailed from './ConnectionFailed.vue';
import { onMounted, ref } from 'vue';
import { fetchTasks, type TaskStatus, type TasksOverview } from '../api/admin';
import { api } from '../api/client';
import { formatTimestamp } from '../format';
import { t } from '../i18n';
import type { TextKey } from '../locales/de';

// Bekannte Aufgaben mit deutschem Namen; neue zeigen bis dahin ihren Code.
const TASK_NAMES: Record<string, TextKey> = {
  reminders: 'taskReminders',
  backup: 'taskBackup',
  station: 'taskStation',
  current_weather: 'taskCurrentWeather',
  report: 'taskReport',
  cleanup: 'taskCleanup',
};

const overview = ref<TasksOverview | null>(null);
const failed = ref(false);

function taskName(task: TaskStatus): string {
  const key = TASK_NAMES[task.name];
  return key === undefined ? task.name : t(key);
}

function lastSuccess(task: TaskStatus): string {
  return task.last_success_at === null
    ? t('adminTaskNeverSucceeded')
    : t('adminTaskLastSuccess', { time: formatTimestamp(task.last_success_at) });
}

// Ein Fehler zählt nur, wenn danach kein Erfolg mehr kam.
function failure(task: TaskStatus): string | null {
  const failedAt = task.last_failure_at;
  if (failedAt === null || (task.last_success_at !== null && task.last_success_at > failedAt)) {
    return null;
  }
  return t('adminTaskFailed', { time: formatTimestamp(failedAt), error: task.last_error ?? '' });
}

onMounted(async () => {
  try {
    overview.value = await fetchTasks(api);
  } catch {
    failed.value = true;
  }
});
</script>

<template>
  <section class="card stack" data-test="tasks">
    <h2 class="section-title">{{ t('adminTasksTitle') }}</h2>
    <ConnectionFailed v-if="failed" />
    <template v-if="overview">
      <p v-if="overview.cron.last_run_at === null" class="notice" role="alert">
        {{ t('adminCronNever') }}
      </p>
      <template v-else>
        <p v-if="overview.cron.stale" class="notice" role="alert">{{ t('adminCronStale') }}</p>
        <p>{{ t('adminCronLastRun', { time: formatTimestamp(overview.cron.last_run_at) }) }}</p>
      </template>
      <div v-for="task in overview.tasks" :key="task.name" class="task" data-test="task">
        <p>
          <strong>{{ taskName(task) }}</strong>
        </p>
        <p>{{ lastSuccess(task) }}</p>
        <p v-if="failure(task)" class="notice" role="alert">{{ failure(task) }}</p>
      </div>
    </template>
  </section>
</template>

<style scoped>
.task {
  display: flex;
  flex-direction: column;
  gap: var(--space-8);
  padding-top: var(--space-12);
  border-top: 1px solid var(--color-line);
}
</style>
