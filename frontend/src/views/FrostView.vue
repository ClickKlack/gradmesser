<script setup lang="ts">
import ConnectionFailed from '../components/ConnectionFailed.vue';
import { ref } from 'vue';
import { api } from '../api/client';
import { FROST_KINDS, fetchFrostAndHeat, type FrostAndHeat, type FrostKind } from '../api/records';
import ExportBar from '../components/ExportBar.vue';
import PageHeader from '../components/PageHeader.vue';
import { formatShortDate } from '../format';
import { t } from '../i18n';
import type { TextKey } from '../locales/de';

const KIND_KEYS: Record<FrostKind, { name: TextKey; rule: TextKey }> = {
  frost: { name: 'frostKindFrost', rule: 'frostRuleFrost' },
  ice: { name: 'frostKindIce', rule: 'frostRuleIce' },
  warm: { name: 'frostKindWarm', rule: 'frostRuleWarm' },
  hot: { name: 'frostKindHot', rule: 'frostRuleHot' },
};

const data = ref<FrostAndHeat | null>(null);
const failed = ref(false);

/** „2025/26“: der Winter läuft vom 1. Juli bis 30. Juni. */
function winterName(startYear: number): string {
  return `${startYear}/${String((startYear + 1) % 100).padStart(2, '0')}`;
}

function dateOrDash(date: string | null): string {
  return date === null ? '–' : formatShortDate(date);
}

async function load(): Promise<void> {
  try {
    data.value = await fetchFrostAndHeat(api);
  } catch {
    failed.value = true;
  }
}

void load();
</script>

<template>
  <div class="page page--wide frost">
    <PageHeader :title="t('frostTitle')" back-to="/analysis" follow-history />

    <ConnectionFailed v-if="failed" />

    <template v-else-if="data">
      <div class="pair">
        <section class="card stack" data-test="years">
          <h2 class="section-title">{{ t('frostYearsTitle') }}</h2>
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th scope="col">{{ t('frostYear') }}</th>
                  <th v-for="kind in FROST_KINDS" :key="kind" scope="col">
                    {{ t(KIND_KEYS[kind].name) }}
                    <span class="rule">{{ t(KIND_KEYS[kind].rule) }}</span>
                  </th>
                  <th scope="col">{{ t('frostReadings') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="row in data.years"
                  :key="row.year"
                  class="link-row"
                  :class="{ unreliable: !row.reliable }"
                >
                  <th scope="row">
                    <RouterLink :to="`/year/${row.year}`">
                      {{ row.year }}<span v-if="row.running" aria-hidden="true">*</span>
                    </RouterLink>
                  </th>
                  <td v-for="kind in FROST_KINDS" :key="kind">{{ row[kind] }}</td>
                  <td>{{ row.readings }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <p class="unit-note">{{ t('frostYearsHint') }} {{ t('frostRunning') }}</p>
        </section>

        <section class="card stack" data-test="winters">
          <h2 class="section-title">{{ t('frostWintersTitle') }}</h2>
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th scope="col">{{ t('frostWinter') }}</th>
                  <th scope="col">{{ t('frostFirst') }}</th>
                  <th scope="col">{{ t('frostLast') }}</th>
                  <th scope="col">{{ t('frostCount') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="winter in data.winters" :key="winter.start_year">
                  <th scope="row">
                    {{ winterName(winter.start_year)
                    }}<span v-if="winter.running" aria-hidden="true">*</span>
                  </th>
                  <td>{{ dateOrDash(winter.first_frost) }}</td>
                  <td>{{ dateOrDash(winter.last_frost) }}</td>
                  <td>{{ winter.frost }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <p class="unit-note">{{ t('frostWintersHint') }} {{ t('frostRunning') }}</p>
        </section>
      </div>

      <section class="card stack" data-test="runs">
        <h2 class="section-title">{{ t('frostRunsTitle') }}</h2>
        <p>{{ t('frostRunsHint') }}</p>
        <div class="runs">
          <div v-for="kind in FROST_KINDS" :key="kind" class="stack" :data-test="`runs-${kind}`">
            <h3 class="run-title">
              {{ t(KIND_KEYS[kind].name) }} <span class="rule">{{ t(KIND_KEYS[kind].rule) }}</span>
            </h3>
            <p v-if="data.runs[kind].length === 0">{{ t('recordsNone') }}</p>
            <table v-else class="data-table">
              <thead>
                <tr>
                  <th scope="col">{{ t('recordsRank') }}</th>
                  <th scope="col">{{ t('frostRunFrom') }}</th>
                  <th scope="col">{{ t('frostRunTo') }}</th>
                  <th scope="col">{{ t('frostRunLength') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="run in data.runs[kind]" :key="run.start" class="link-row">
                  <td>{{ run.rank }}.</td>
                  <th scope="row">
                    <RouterLink :to="`/day/${run.start}`">{{
                      formatShortDate(run.start)
                    }}</RouterLink>
                  </th>
                  <td>{{ formatShortDate(run.end) }}</td>
                  <td>{{ run.length }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>
    </template>
    <ExportBar />
  </div>
</template>

<style scoped>
.pair {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 34rem), 1fr));
  gap: var(--space-24);
  align-items: start;
}

.runs {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 26rem), 1fr));
  gap: var(--space-24);
  align-items: start;
}

.pair > *,
.runs > * {
  min-width: 0;
}

.table-scroll {
  max-height: 36rem;
  overflow: auto;
}

.table-scroll thead th {
  position: sticky;
  top: 0;
  z-index: 2;
  background: var(--color-surface);
}

.rule {
  display: block;
  font-size: 1rem;
  font-weight: 400;
}

.run-title {
  margin: 0;
  font-size: 1.375rem;
}

.unreliable td,
.unreliable th {
  font-style: italic;
}
</style>
