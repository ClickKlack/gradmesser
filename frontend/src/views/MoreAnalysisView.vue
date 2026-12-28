<script setup lang="ts">
import NavIcon from '../components/NavIcon.vue';
import PageHeader from '../components/PageHeader.vue';
import { t } from '../i18n';
import { berlinClock } from '../target-time';
import { useWideScreen } from '../wide-screen';

const wide = useWideScreen();
const today = berlinClock(new Date()).date;
const thisMonth = Number(today.slice(5, 7));
const thisYear = today.slice(0, 4);
</script>

<template>
  <div class="page more-analysis">
    <PageHeader :title="t('analysisMoreTitle')" back-to="/analysis" follow-history />
    <nav class="more-links">
      <RouterLink to="/tables" class="button button--secondary" data-test="tables">
        <NavIcon name="tables" />
        {{ t('analysisTables') }}
      </RouterLink>
      <RouterLink :to="`/months/${thisMonth}`" class="button button--secondary" data-test="months">
        <NavIcon name="months" />
        {{ t('analysisMonths') }}
      </RouterLink>
      <RouterLink to="/compare/years" class="button button--secondary" data-test="compare-years">
        <NavIcon name="compare-years" />
        {{ t('analysisCompareYears') }}
      </RouterLink>
      <RouterLink
        to="/compare/periods"
        class="button button--secondary"
        data-test="compare-periods"
      >
        <NavIcon name="compare-periods" />
        {{ t('analysisComparePeriods') }}
      </RouterLink>
      <RouterLink to="/seasons" class="button button--secondary" data-test="seasons">
        <NavIcon name="seasons" />
        {{ t('analysisSeasons') }}
      </RouterLink>
      <RouterLink to="/decades" class="button button--secondary" data-test="decades">
        <NavIcon name="decades" />
        {{ t('analysisDecades') }}
      </RouterLink>
      <RouterLink to="/trend" class="button button--secondary" data-test="trend">
        <NavIcon name="trend" />
        {{ t('analysisTrend') }}
      </RouterLink>
      <RouterLink :to="`/station/${thisYear}`" class="button button--secondary" data-test="station">
        <NavIcon name="station" />
        {{ t('analysisStation') }}
      </RouterLink>
      <!-- Vollständigkeit, Heatmap und Verteilung gibt es nur am Desktop (SPEC 7.3). -->
      <RouterLink
        v-if="wide"
        to="/completeness"
        class="button button--secondary"
        data-test="completeness"
      >
        <NavIcon name="completeness" />
        {{ t('analysisCompleteness') }}
      </RouterLink>
      <RouterLink v-if="wide" to="/heatmap" class="button button--secondary" data-test="heatmap">
        <NavIcon name="heatmap" />
        {{ t('analysisHeatmap') }}
      </RouterLink>
      <RouterLink
        v-if="wide"
        to="/distribution"
        class="button button--secondary"
        data-test="distribution"
      >
        <NavIcon name="distribution" />
        {{ t('analysisDistribution') }}
      </RouterLink>
      <RouterLink to="/export" class="button button--secondary" data-test="export">
        <NavIcon name="export" />
        {{ t('analysisExport') }}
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
