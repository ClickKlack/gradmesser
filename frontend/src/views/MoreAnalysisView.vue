<script setup lang="ts">
import PageHeader from '../components/PageHeader.vue';
import { t } from '../i18n';
import { berlinClock } from '../target-time';
import { useWideScreen } from '../wide-screen';

const wide = useWideScreen();
const thisMonth = Number(berlinClock(new Date()).date.slice(5, 7));
</script>

<template>
  <div class="page more-analysis">
    <PageHeader :title="t('analysisMoreTitle')" back-to="/analysis" follow-history />
    <nav class="more-links">
      <RouterLink to="/tables" class="button button--secondary" data-test="tables">
        {{ t('analysisTables') }}
      </RouterLink>
      <RouterLink :to="`/months/${thisMonth}`" class="button button--secondary" data-test="months">
        {{ t('analysisMonths') }}
      </RouterLink>
      <RouterLink to="/compare/years" class="button button--secondary" data-test="compare-years">
        {{ t('analysisCompareYears') }}
      </RouterLink>
      <RouterLink
        to="/compare/periods"
        class="button button--secondary"
        data-test="compare-periods"
      >
        {{ t('analysisComparePeriods') }}
      </RouterLink>
      <RouterLink to="/seasons" class="button button--secondary" data-test="seasons">
        {{ t('analysisSeasons') }}
      </RouterLink>
      <RouterLink to="/decades" class="button button--secondary" data-test="decades">
        {{ t('analysisDecades') }}
      </RouterLink>
      <RouterLink to="/trend" class="button button--secondary" data-test="trend">
        {{ t('analysisTrend') }}
      </RouterLink>
      <!-- Vollständigkeit, Heatmap und Verteilung gibt es nur am Desktop (SPEC 7.3). -->
      <RouterLink
        v-if="wide"
        to="/completeness"
        class="button button--secondary"
        data-test="completeness"
      >
        {{ t('analysisCompleteness') }}
      </RouterLink>
      <RouterLink v-if="wide" to="/heatmap" class="button button--secondary" data-test="heatmap">
        {{ t('analysisHeatmap') }}
      </RouterLink>
      <RouterLink
        v-if="wide"
        to="/distribution"
        class="button button--secondary"
        data-test="distribution"
      >
        {{ t('analysisDistribution') }}
      </RouterLink>
    </nav>
  </div>
</template>

<style scoped>
.more-links {
  display: flex;
  flex-direction: column;
  gap: var(--space-12);
}
</style>
