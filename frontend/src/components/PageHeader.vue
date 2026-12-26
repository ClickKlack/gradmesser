<script setup lang="ts">
import { t } from '../i18n';

defineProps<{ title: string; backTo: string }>();
</script>

<template>
  <header class="page-header">
    <RouterLink :to="backTo" class="button button--small">{{ t('back') }}</RouterLink>
    <h1 class="page-title">{{ title }}</h1>
  </header>
</template>

<style scoped>
.page-header {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: var(--space-16);
}
</style>
