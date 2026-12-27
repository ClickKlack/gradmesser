<script setup lang="ts">
import ConnectionFailed from '../components/ConnectionFailed.vue';
import { computed, onMounted, ref } from 'vue';
import { api } from '../api/client';
import { fetchHeatmap, type Heatmap } from '../api/heatmap';
import type { ReadingField } from '../api/history';
import { readingDatesOfMonth } from '../calendar';
import {
  heatmapChartOption,
  heatmapHeight,
  LIMITS,
  type HeatmapMode,
} from '../charts/heatmap-chart';
import ExportBar from '../components/ExportBar.vue';
import ChartView from '../components/ChartView.vue';
import ChoiceGroup from '../components/ChoiceGroup.vue';
import FieldChoice from '../components/FieldChoice.vue';
import NavIcon from '../components/NavIcon.vue';
import PageHeader from '../components/PageHeader.vue';
import { FIELD_KEYS } from '../fields';
import {
  formatMeanDegrees,
  formatMonthShort,
  formatShortDate,
  formatSignedDegrees,
} from '../format';
import { t } from '../i18n';

/** Heatmap A9 (SPEC 7.3): Jahre × 72 Stichtage, Farbe als Wert oder Abweichung. */
const heatmap = ref<Heatmap | null>(null);
const failed = ref(false);
const field = ref<ReadingField>('current');
const mode = ref<HeatmapMode>('anomaly');
const cell = ref<{ slot: number; row: number } | null>(null);

const monthLabels = Array.from({ length: 12 }, (_, index) => formatMonthShort(index + 1));
const modes = computed(() => [
  { value: 'anomaly' as const, label: t('heatmapModeAnomaly') },
  { value: 'value' as const, label: t('heatmapModeValue') },
]);

const span = computed(() => {
  const period = heatmap.value?.reference_period;
  return period === undefined ? '' : `${period.start_year}–${period.end_year}`;
});

const chartOption = computed(() => {
  const data = heatmap.value;
  if (data === null) {
    return null;
  }
  const grid = mode.value === 'value' ? data[field.value].values : data[field.value].anomalies;
  return heatmapChartOption({
    rows: data.years.map((year, index) => ({ ...year, cells: grid[index] ?? [] })),
    mode: mode.value,
    monthLabels,
    coldLabel: mode.value === 'value' ? t('heatmapCold') : t('heatmapColder'),
    warmLabel: mode.value === 'value' ? t('heatmapWarm') : t('heatmapWarmer'),
  });
});

const chartHeight = computed(() => `${heatmapHeight(heatmap.value?.years.length ?? 0)}px`);

function pointed(value: number[]): void {
  const [slot, row] = value;
  if (slot !== undefined && row !== undefined) {
    cell.value = { slot, row };
  }
}

/** Datum und beide Zahlen der Zelle, unabhängig davon, was die Farbe zeigt. */
const pointLine = computed(() => {
  const data = heatmap.value;
  const chosen = cell.value;
  const year = chosen === null ? undefined : data?.years[chosen.row];
  if (data === null || chosen === null || year === undefined) {
    return t('chartPointHint');
  }
  const month = Math.floor(chosen.slot / 6) + 1;
  const date = readingDatesOfMonth(year.year, month)[chosen.slot % 6] ?? '';
  const value = data[field.value].values[chosen.row]?.[chosen.slot] ?? null;
  const anomaly = data[field.value].anomalies[chosen.row]?.[chosen.slot] ?? null;
  if (value === null) {
    return t('heatmapPointGap', { date: formatShortDate(date) });
  }
  return anomaly === null
    ? t('heatmapPointValue', { date: formatShortDate(date), value: formatMeanDegrees(value) })
    : t('heatmapPointLine', {
        date: formatShortDate(date),
        value: formatMeanDegrees(value),
        anomaly: formatSignedDegrees(anomaly),
      });
});

const colorHint = computed(() =>
  mode.value === 'value'
    ? t('heatmapValueHint', { limit: String(LIMITS.value) })
    : t('heatmapAnomalyHint', { span: span.value, limit: String(LIMITS.anomaly) }),
);

onMounted(async () => {
  try {
    heatmap.value = await fetchHeatmap(api);
  } catch {
    failed.value = true;
  }
});
</script>

<template>
  <div class="page page--wide stats">
    <PageHeader :title="t('heatmapTitle')" back-to="/analysis/more" follow-history />

    <div class="heatmap-choices">
      <FieldChoice v-model="field" />
      <ChoiceGroup v-model="mode" :label="t('heatmapModeChoice')" :options="modes" name="mode" />
    </div>

    <ConnectionFailed v-if="failed" />

    <section v-if="heatmap && chartOption" class="card stack">
      <p data-test="color-hint">{{ colorHint }}</p>
      <p>{{ t('heatmapGapHint') }}</p>
      <ChartView
        downloadable
        :option="chartOption"
        :label="t('heatmapChartLabel', { field: t(FIELD_KEYS[field]) })"
        :style="{ '--chart-height': chartHeight }"
        @item="pointed"
      />
      <p class="chart-point" aria-live="polite" data-test="point">{{ pointLine }}</p>
      <RouterLink to="/tables" class="button button--secondary" data-test="tables">
        <NavIcon name="tables" />
        {{ t('heatmapTables') }}
      </RouterLink>
    </section>
    <ExportBar :excel="false" />
  </div>
</template>

<style scoped>
.heatmap-choices {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: var(--space-24);
}
</style>
