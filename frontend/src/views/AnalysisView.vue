<script setup lang="ts">
import NavIcon from '../components/NavIcon.vue';
import PageHeader from '../components/PageHeader.vue';
import { t } from '../i18n';
import { berlinClock } from '../target-time';
import { useWideScreen } from '../wide-screen';

const today = berlinClock(new Date()).date;
const wide = useWideScreen();
</script>

<template>
  <div class="page analysis">
    <PageHeader :title="t('analysisTitle')" back-to="/" follow-history />
    <!-- Fünf große Knöpfe, darunter „Mehr Auswertungen“ (SPEC 7.3). -->
    <nav class="analysis-links">
      <RouterLink to="/history" class="button button--secondary" data-test="day">
        <NavIcon name="day" />
        {{ t('analysisDay') }}
      </RouterLink>
      <RouterLink
        :to="`/month/${today.slice(0, 7)}`"
        class="button button--secondary"
        data-test="this-month"
      >
        <NavIcon name="month" />
        {{ t('analysisThisMonth') }}
      </RouterLink>
      <RouterLink
        :to="`/year/${today.slice(0, 4)}`"
        class="button button--secondary"
        data-test="this-year"
      >
        <NavIcon name="year" />
        {{ t('analysisThisYear') }}
      </RouterLink>
      <RouterLink to="/records" class="button button--secondary" data-test="records">
        <NavIcon name="records" />
        {{ t('analysisRecords') }}
      </RouterLink>
      <RouterLink to="/frost" class="button button--secondary" data-test="frost">
        <NavIcon name="frost" />
        {{ t('analysisFrost') }}
      </RouterLink>
      <!-- Am Desktop sind die Tabellen eine Hauptansicht (SPEC 7.6). -->
      <RouterLink v-if="wide" to="/tables" class="button button--secondary" data-test="tables">
        <NavIcon name="tables" />
        {{ t('analysisTables') }}
      </RouterLink>
    </nav>
    <RouterLink to="/analysis/more" class="button button--small more" data-test="more">
      <NavIcon name="more" />
      {{ t('analysisMore') }}
    </RouterLink>
    <RouterLink to="/export" class="button button--small more" data-test="export">
      <NavIcon name="export" />
      {{ t('analysisExport') }}
    </RouterLink>
  </div>
</template>

<style scoped>
.analysis-links {
  display: flex;
  flex-direction: column;
  gap: var(--space-12);
}

.more {
  align-self: flex-start;
}
</style>
