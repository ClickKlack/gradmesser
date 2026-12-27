<script setup lang="ts">
import ConnectionFailed from '../components/ConnectionFailed.vue';
import { onMounted, ref } from 'vue';
import { api } from '../api/client';
import type { ReadingField } from '../api/history';
import { fetchDecades, type Decade, type DecadeStatistics } from '../api/periods';
import ExportBar from '../components/ExportBar.vue';
import FieldChoice from '../components/FieldChoice.vue';
import PageHeader from '../components/PageHeader.vue';
import { formatDegrees, formatMeanDegrees, formatSignedDegrees } from '../format';
import { t } from '../i18n';

/** Jahrzehnte, A8 (SPEC 7.3): Kennzahlen mit Anzahl und Vollständigkeit. */
const statistics = ref<DecadeStatistics | null>(null);
const failed = ref(false);
const field = ref<ReadingField>('current');

function label(decade: Decade): string {
  return t('decadesLabel', { decade: String(decade.decade).slice(2) });
}

function note(decade: Decade): string {
  if (decade.from_year === decade.to_year) {
    return t('decadesOnly', { year: String(decade.from_year) });
  }
  return decade.running ? t('completenessRunning') : '';
}

function values(decade: Decade): string {
  const n = decade[field.value].n;
  const percent = decade.expected === 0 ? 0 : Math.round((n / decade.expected) * 100);
  return t('decadesValues', {
    n: String(n),
    expected: String(decade.expected),
    percent: String(percent),
  });
}

/** Abgeschlossene Jahre des Jahrzehnts; das laufende Jahr zählt nie. */
function closedYears(decade: Decade): number {
  return decade.to_year - decade.from_year + (decade.running ? 0 : 1);
}

onMounted(async () => {
  try {
    statistics.value = await fetchDecades(api);
  } catch {
    failed.value = true;
  }
});
</script>

<template>
  <div class="page page--wide stats">
    <PageHeader :title="t('decadesTitle')" back-to="/analysis/more" follow-history />
    <FieldChoice v-model="field" />

    <ConnectionFailed v-if="failed" />

    <section v-if="statistics" class="card stack">
      <table class="data-table data-table--wrap" data-test="decades">
        <thead>
          <tr>
            <th scope="col">{{ t('decadesColumn') }}</th>
            <th scope="col">{{ t('statsMean') }}</th>
            <th scope="col" class="wide-only">{{ t('statsMedian') }}</th>
            <th scope="col" class="wide-only">{{ t('statsMin') }}</th>
            <th scope="col" class="wide-only">{{ t('statsMax') }}</th>
            <th scope="col" class="wide-only">{{ t('decadesSpread') }}</th>
            <th scope="col">{{ t('trendAnomalyColumn') }}</th>
            <th scope="col">{{ t('decadesValuesColumn') }}</th>
            <th scope="col" class="wide-only">{{ t('decadesYearsColumn') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="decade in statistics.decades" :key="decade.decade">
            <th scope="row">
              {{ label(decade) }}
              <span v-if="note(decade)" class="cell-detail">{{ note(decade) }}</span>
            </th>
            <td>{{ formatMeanDegrees(decade[field].mean_tenths) }}</td>
            <td class="wide-only">{{ formatMeanDegrees(decade[field].median_tenths) }}</td>
            <td class="wide-only">{{ formatDegrees(decade[field].min_tenths) }}</td>
            <td class="wide-only">{{ formatDegrees(decade[field].max_tenths) }}</td>
            <td class="wide-only">
              {{ formatMeanDegrees(decade[field].standard_deviation_tenths) }}
            </td>
            <td>{{ formatSignedDegrees(decade[field].anomaly_tenths) }}</td>
            <td>{{ values(decade) }}</td>
            <td class="wide-only">
              {{
                t('decadesYears', {
                  n: String(decade[field].reliable_years),
                  total: String(closedYears(decade)),
                })
              }}
            </td>
          </tr>
        </tbody>
      </table>
      <p class="unit-note">{{ t('unitNote') }}</p>
      <p data-test="hint">
        {{
          t('decadesHint', {
            start: String(statistics.reference_period.start_year),
            end: String(statistics.reference_period.end_year),
            n: String(statistics.year_threshold),
          })
        }}
      </p>
    </section>
    <ExportBar />
  </div>
</template>
