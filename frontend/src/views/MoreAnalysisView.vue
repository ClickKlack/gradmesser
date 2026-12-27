<script setup lang="ts">
import PageHeader from '../components/PageHeader.vue';
import { t } from '../i18n';
import { useWideScreen } from '../wide-screen';

const wide = useWideScreen();
</script>

<template>
  <div class="page more-analysis">
    <PageHeader :title="t('analysisMoreTitle')" back-to="/analysis" follow-history />
    <nav class="more-links">
      <RouterLink to="/tables" class="button button--secondary" data-test="tables">
        {{ t('analysisTables') }}
      </RouterLink>
      <RouterLink to="/trend" class="button button--secondary" data-test="trend">
        {{ t('analysisTrend') }}
      </RouterLink>
      <!-- Vollständigkeit gibt es nur am Desktop (SPEC 7.3). -->
      <RouterLink
        v-if="wide"
        to="/completeness"
        class="button button--secondary"
        data-test="completeness"
      >
        {{ t('analysisCompleteness') }}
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
