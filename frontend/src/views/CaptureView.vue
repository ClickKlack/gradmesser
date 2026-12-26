<script setup lang="ts">
import PageHeader from '../components/PageHeader.vue';
import { formatDayMonth } from '../format';
import { t } from '../i18n';

defineProps<{ date: string }>();
</script>

<template>
  <div class="page">
    <PageHeader :title="t('captureTitle', { date: formatDayMonth(date) })" back-to="/" />
    <main class="card">
      <p>{{ t('capturePending') }}</p>
    </main>
  </div>
</template>
