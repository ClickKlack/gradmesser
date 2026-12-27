<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { formatMonthName } from '../format';
import { t } from '../i18n';
import { previousMonth, reportMonths, reportPreviewUrl, reportYears } from '../report-month';

/** Excel-Liste eines Monats ansehen, bevor sie verschickt wird (SPEC 9.2). */
const now = new Date();
const start = previousMonth(now);
const year = ref(start.year);
const month = ref(start.month);
const years = reportYears(now);
const months = computed(() => reportMonths(year.value, now));
const url = computed(() => reportPreviewUrl({ year: year.value, month: month.value }));

// Im laufenden Jahr gibt es keine künftigen Monate; dann den letzten möglichen nehmen.
watch(months, (available) => {
  month.value = Math.min(month.value, available.length);
});
</script>

<template>
  <section class="card stack" data-test="report">
    <h2 class="section-title">{{ t('adminReportTitle') }}</h2>
    <p>{{ t('adminReportHint') }}</p>
    <div class="report-choice">
      <label class="field">
        <span class="field-label">{{ t('adminReportMonth') }}</span>
        <select v-model.number="month" class="select" data-test="report-month">
          <option v-for="value in months" :key="value" :value="value">
            {{ formatMonthName(value) }}
          </option>
        </select>
      </label>
      <label class="field">
        <span class="field-label">{{ t('adminReportYear') }}</span>
        <select v-model.number="year" class="select" data-test="report-year">
          <option v-for="value in years" :key="value" :value="value">{{ value }}</option>
        </select>
      </label>
    </div>
    <!-- Ein normaler Link: Der Browser lädt die Datei mit der Anmeldung des Geräts herunter. -->
    <a class="button button--secondary" :href="url" download data-test="report-preview">
      {{ t('adminReportPreview') }}
    </a>
  </section>
</template>

<style scoped>
.report-choice {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--space-12);
}
</style>
