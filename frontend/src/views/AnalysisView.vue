<script setup lang="ts">
import PageHeader from '../components/PageHeader.vue';
import { t } from '../i18n';
import { berlinClock } from '../target-time';

const today = berlinClock(new Date()).date;
</script>

<template>
  <div class="page analysis">
    <PageHeader :title="t('analysisTitle')" back-to="/" follow-history />
    <nav class="analysis-links">
      <RouterLink
        :to="`/month/${today.slice(0, 7)}`"
        class="button button--secondary"
        data-test="this-month"
      >
        {{ t('analysisThisMonth') }}
      </RouterLink>
      <RouterLink
        :to="`/year/${today.slice(0, 4)}`"
        class="button button--secondary"
        data-test="this-year"
      >
        {{ t('analysisThisYear') }}
      </RouterLink>
      <RouterLink to="/tables" class="button button--secondary" data-test="tables">
        {{ t('analysisTables') }}
      </RouterLink>
    </nav>
  </div>
</template>

<style scoped>
.analysis-links {
  display: flex;
  flex-direction: column;
  gap: var(--space-12);
}
</style>
