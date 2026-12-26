<script setup lang="ts">
import PageHeader from '../components/PageHeader.vue';
import { t } from '../i18n';
</script>

<template>
  <div class="page more-analysis">
    <PageHeader :title="t('analysisMoreTitle')" back-to="/analysis" follow-history />
    <nav class="more-links">
      <RouterLink to="/tables" class="button button--secondary" data-test="tables">
        {{ t('analysisTables') }}
      </RouterLink>
    </nav>
    <p>{{ t('analysisMoreLater') }}</p>
  </div>
</template>

<style scoped>
.more-links {
  display: flex;
  flex-direction: column;
  gap: var(--space-12);
}
</style>
