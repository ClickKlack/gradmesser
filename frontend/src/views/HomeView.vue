<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { fetchStatus, type ServerStatus } from '../api/status';
import { formatLongDate } from '../format';
import { t } from '../i18n';

const status = ref<ServerStatus | null>(null);
const unreachable = ref(false);

onMounted(async () => {
  try {
    status.value = await fetchStatus();
  } catch {
    unreachable.value = true;
  }
});
</script>

<template>
  <div class="page">
    <header class="app-header">
      <p class="app-name">{{ t('appName') }}</p>
      <p class="app-subtitle">{{ t('appSubtitle') }}</p>
    </header>

    <main class="card">
      <p>{{ t('homeUnderConstruction') }}</p>
    </main>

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
.page {
  display: flex;
  flex-direction: column;
  gap: var(--space-24);
  min-height: 100vh;
  padding: var(--space-20);
}

.app-name {
  font-size: 1.625rem;
  font-weight: 700;
  color: var(--color-primary);
}

.app-subtitle {
  font-size: 1.25rem;
}

.card {
  background: var(--color-surface);
  border-radius: var(--radius-large);
  padding: var(--space-24);
}

.version {
  margin-top: auto;
}

.commit {
  font-variant-numeric: tabular-nums;
}

.notice {
  background: var(--color-notice);
  border-radius: var(--radius-large);
  padding: var(--space-16);
}
</style>
