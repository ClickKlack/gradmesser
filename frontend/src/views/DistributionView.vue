<script setup lang="ts">
import ConnectionFailed from '../components/ConnectionFailed.vue';
import { computed, onMounted, ref } from 'vue';
import { api } from '../api/client';
import { fetchDistribution, type Distribution } from '../api/distribution';
import type { ReadingField } from '../api/history';
import { axisDegrees } from '../charts/common';
import { boxplotOption, histogramOption } from '../charts/distribution-chart';
import ExportBar from '../components/ExportBar.vue';
import ChartView from '../components/ChartView.vue';
import FieldChoice from '../components/FieldChoice.vue';
import PageHeader from '../components/PageHeader.vue';
import { FIELD_KEYS } from '../fields';
import { formatDegrees, formatMeanDegrees, formatMonthName, formatMonthShort } from '../format';
import { t } from '../i18n';
import { berlinClock } from '../target-time';

/** Verteilung A13 (SPEC 7.3): Boxplot je Monat und Histogramm eines Monats. */
const distribution = ref<Distribution | null>(null);
const failed = ref(false);
const field = ref<ReadingField>('current');
const month = ref(Number(berlinClock(new Date()).date.slice(5, 7)));
const boxPoint = ref<number | null>(null);
const binPoint = ref<number | null>(null);

const monthLabels = Array.from({ length: 12 }, (_, index) => formatMonthShort(index + 1));
const months = computed(() => distribution.value?.[field.value].months ?? []);
const chosen = computed(() => months.value[month.value - 1]);

const boxOption = computed(() =>
  months.value.length === 0
    ? null
    : boxplotOption({ months: months.value, field: field.value, monthLabels }),
);

const binOption = computed(() =>
  chosen.value === undefined || chosen.value.n === 0
    ? null
    : histogramOption({
        bins: chosen.value.histogram,
        field: field.value,
        countLabel: t('distributionCount'),
      }),
);

const boxLine = computed(() => {
  const item = boxPoint.value === null ? undefined : months.value[boxPoint.value];
  if (item === undefined) {
    return t('chartPointHint');
  }
  return item.n === 0
    ? t('distributionPointEmpty', { month: formatMonthName(item.month) })
    : t('distributionBoxLine', {
        month: formatMonthName(item.month),
        min: formatDegrees(item.min_tenths),
        p25: formatMeanDegrees(item.p25_tenths),
        median: formatMeanDegrees(item.median_tenths),
        p75: formatMeanDegrees(item.p75_tenths),
        max: formatDegrees(item.max_tenths),
        n: String(item.n),
      });
});

const binLine = computed(() => {
  const width = distribution.value?.bin_tenths ?? 10;
  const bin = binPoint.value === null ? undefined : chosen.value?.histogram[binPoint.value];
  if (bin === undefined) {
    return t('chartPointHint');
  }
  return t('distributionBinLine', {
    // Klassengrenzen sind ganze Grad, wie an der Achse.
    from: axisDegrees(bin.from_tenths / 10),
    to: axisDegrees((bin.from_tenths + width) / 10),
    count: String(bin.count),
  });
});

function choose(value: number): void {
  month.value = value;
  binPoint.value = null;
}

onMounted(async () => {
  try {
    distribution.value = await fetchDistribution(api);
  } catch {
    failed.value = true;
  }
});
</script>

<template>
  <div class="page page--wide stats">
    <PageHeader :title="t('distributionTitle')" back-to="/analysis/more" follow-history />
    <FieldChoice v-model="field" />

    <ConnectionFailed v-if="failed" />

    <div v-if="distribution" class="stats-grid">
      <div class="stack stats-side">
        <section class="card stack">
          <h2 class="section-title">{{ t('distributionTableTitle') }}</h2>
          <div class="table-scroll">
            <table class="data-table" data-test="table">
              <thead>
                <tr>
                  <th scope="col">{{ t('yearMonthColumn') }}</th>
                  <th scope="col">{{ t('distributionMin') }}</th>
                  <th scope="col">{{ t('distributionP25') }}</th>
                  <th scope="col">{{ t('distributionMedian') }}</th>
                  <th scope="col">{{ t('distributionP75') }}</th>
                  <th scope="col">{{ t('distributionMax') }}</th>
                  <th scope="col">{{ t('distributionN') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="item in months"
                  :key="item.month"
                  :class="{ chosen: item.month === month }"
                >
                  <th scope="row">{{ formatMonthName(item.month) }}</th>
                  <td>{{ formatDegrees(item.min_tenths) }}</td>
                  <td>{{ formatMeanDegrees(item.p25_tenths) }}</td>
                  <td>{{ formatMeanDegrees(item.median_tenths) }}</td>
                  <td>{{ formatMeanDegrees(item.p75_tenths) }}</td>
                  <td>{{ formatDegrees(item.max_tenths) }}</td>
                  <td>{{ item.n }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <p class="unit-note">{{ t('unitNote') }}</p>
          <p>{{ t('distributionHint') }}</p>
        </section>
      </div>

      <div class="stack stats-course">
        <section class="card stack">
          <h2 class="section-title">{{ t('distributionBoxTitle') }}</h2>
          <ChartView
            v-if="boxOption"
            downloadable
            :option="boxOption"
            :label="t('distributionBoxLabel', { field: t(FIELD_KEYS[field]) })"
            @point="boxPoint = $event"
          />
          <p class="chart-point" aria-live="polite" data-test="box-point">{{ boxLine }}</p>
        </section>

        <section class="card stack">
          <h2 class="section-title">{{ t('distributionHistogramTitle') }}</h2>
          <label class="field month-field">
            <span class="field-label">{{ t('recordsMonthChoice') }}</span>
            <select
              class="select"
              :value="month"
              data-test="month"
              @change="choose(Number(($event.target as HTMLSelectElement).value))"
            >
              <option v-for="value in 12" :key="value" :value="value">
                {{ formatMonthName(value) }}
              </option>
            </select>
          </label>
          <template v-if="binOption && chosen">
            <ChartView
              downloadable
              :option="binOption"
              :label="
                t('distributionHistogramLabel', {
                  field: t(FIELD_KEYS[field]),
                  month: formatMonthName(chosen.month),
                })
              "
              @point="binPoint = $event"
            />
            <p class="chart-point" aria-live="polite" data-test="bin-point">{{ binLine }}</p>
          </template>
          <p v-else data-test="no-values">{{ t('recordsNone') }}</p>
        </section>
      </div>
    </div>
    <ExportBar />
  </div>
</template>

<style scoped>
.data-table .chosen > * {
  font-weight: 700;
  background: var(--color-background);
}

.month-field {
  max-width: 16rem;
}
</style>
