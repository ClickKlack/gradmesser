<script setup lang="ts">
import ConnectionFailed from '../components/ConnectionFailed.vue';
import { computed, onMounted, ref } from 'vue';
import { api } from '../api/client';
import {
  fetchCompleteness,
  type CompletenessStatistics,
  type CompletenessYear,
} from '../api/completeness';
import { READING_FIELDS } from '../api/history';
import ExportBar from '../components/ExportBar.vue';
import PageHeader from '../components/PageHeader.vue';
import { FIELD_KEYS } from '../fields';
import { formatDayMonthShort } from '../format';
import { t } from '../i18n';

/** Vollständigkeit A14 (SPEC 7.3): erfasste Stichtage je Jahr und die Lücken. */
const statistics = ref<CompletenessStatistics | null>(null);
const failed = ref(false);

const threshold = computed(() => String(statistics.value?.year_threshold ?? ''));

function missingText(year: CompletenessYear): string {
  if (year.missing.length === 0) {
    return t('completenessNone');
  }
  return year.missing.map(formatDayMonthShort).join(', ');
}

onMounted(async () => {
  try {
    statistics.value = await fetchCompleteness(api);
  } catch {
    failed.value = true;
  }
});
</script>

<template>
  <div class="page page--wide">
    <PageHeader :title="t('completenessTitle')" back-to="/analysis/more" follow-history />

    <ConnectionFailed v-if="failed" />

    <section v-if="statistics" class="card stack">
      <p data-test="hint">{{ t('completenessHint', { n: threshold }) }}</p>
      <table class="data-table data-table--wrap" data-test="years">
        <thead>
          <tr>
            <th scope="col" rowspan="2">{{ t('completenessYearColumn') }}</th>
            <th scope="col" rowspan="2">{{ t('completenessRecordedColumn') }}</th>
            <th scope="colgroup" colspan="3" class="group-head">
              {{ t('completenessValuesColumn') }}
            </th>
            <th scope="col" rowspan="2" class="missing">
              {{ t('completenessMissingColumn') }}
            </th>
            <th scope="col" rowspan="2" data-export="skip">
              <span class="visually-hidden">{{ t('dayOpen') }}</span>
            </th>
          </tr>
          <tr>
            <th v-for="name in READING_FIELDS" :key="name" scope="col">
              {{ t(FIELD_KEYS[name]) }}
            </th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="year in statistics.years" :key="year.year" class="link-row">
            <th scope="row">
              <RouterLink :to="`/year/${year.year}`">{{ year.year }}</RouterLink>
              <span v-if="year.running" class="cell-detail">{{ t('completenessRunning') }}</span>
            </th>
            <td>
              {{
                t('completenessRecorded', {
                  n: String(year.readings),
                  expected: String(year.expected),
                })
              }}
            </td>
            <td
              v-for="name in READING_FIELDS"
              :key="name"
              :class="{ unreliable: !year[name].reliable }"
            >
              {{ year[name].n }}
            </td>
            <td class="missing">{{ missingText(year) }}</td>
            <td class="row-chevron" aria-hidden="true">›</td>
          </tr>
        </tbody>
      </table>
      <p>{{ t('completenessIncomplete') }}</p>
    </section>
    <ExportBar />
  </div>
</template>

<style scoped>
/* Die Liste nimmt den restlichen Platz und bricht um, statt aus der Karte zu laufen. */
.missing {
  width: 100%;
  min-width: 20ch;
  text-align: left;
  white-space: normal;
}

.group-head {
  text-align: center;
}

thead tr:first-child th {
  vertical-align: bottom;
}
</style>
