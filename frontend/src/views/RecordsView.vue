<script setup lang="ts">
import ConnectionFailed from '../components/ConnectionFailed.vue';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../api/client';
import { READING_FIELDS, type ReadingField } from '../api/history';
import { fetchRecords, type JumpRecord, type RankedValue, type Records } from '../api/records';
import ExportBar from '../components/ExportBar.vue';
import FieldChoice from '../components/FieldChoice.vue';
import PageHeader from '../components/PageHeader.vue';
import RankTable, { type RankRow } from '../components/RankTable.vue';
import { formatDegrees, formatMonthName, formatShortDate, formatSignedDegrees } from '../format';
import { t } from '../i18n';

const route = useRoute();
const router = useRouter();
const records = ref<Records | null>(null);
const failed = ref(false);

/** Monat und Messgröße stehen in der Adresse, damit „Zurück“ dieselbe Liste zeigt. */
const month = computed<number | null>(() => {
  const value = Number(route.query.month);
  return Number.isInteger(value) && value >= 1 && value <= 12 ? value : null;
});
const field = computed<ReadingField>({
  get: () => {
    const value = route.query.field;
    return READING_FIELDS.includes(value as ReadingField) ? (value as ReadingField) : 'current';
  },
  set: (value) => void router.replace({ query: { ...route.query, field: value } }),
});
const monthNames = Array.from({ length: 12 }, (_, index) => formatMonthName(index + 1));

function pickMonth(event: Event): void {
  const value = (event.target as HTMLSelectElement).value;
  const query = { ...route.query, month: value === '' ? undefined : value };
  void router.replace({ query });
}

function valueRows(list: RankedValue[]): RankRow[] {
  return list.map((entry) => ({
    key: entry.reading_date,
    rank: entry.rank,
    date: entry.reading_date,
    cells: [formatDegrees(entry.value_tenths)],
  }));
}

function jumpRows(list: JumpRecord[]): RankRow[] {
  return list.map((jump) => ({
    key: jump.reading_date,
    rank: jump.rank,
    date: jump.reading_date,
    cells: [
      `${formatShortDate(jump.from_date)}: ${formatDegrees(jump.from_tenths)}`,
      formatDegrees(jump.to_tenths),
      formatSignedDegrees(jump.value_tenths),
    ],
  }));
}

const fieldRecords = computed(() => records.value?.fields[field.value] ?? null);
const rangeRows = computed<RankRow[]>(() =>
  (records.value?.range.largest ?? []).map((entry) => ({
    key: entry.reading_date,
    rank: entry.rank,
    date: entry.reading_date,
    cells: [
      formatDegrees(entry.value_tenths),
      formatDegrees(entry.min_tenths),
      formatDegrees(entry.max_tenths),
    ],
  })),
);

function basis(n: number): string {
  return month.value === null
    ? t('recordsBasis', { n: String(n) })
    : t('recordsBasisMonth', { n: String(n), month: formatMonthName(month.value) });
}

let latest = 0;

async function load(): Promise<void> {
  latest += 1;
  const mine = latest;
  failed.value = false;
  try {
    const loaded = await fetchRecords(api, month.value);
    if (mine === latest) {
      records.value = loaded;
    }
  } catch {
    failed.value = mine === latest;
  }
}

watch(month, () => void load(), { immediate: true });
</script>

<template>
  <div class="page page--wide records">
    <PageHeader :title="t('recordsTitle')" back-to="/analysis" follow-history />

    <div class="choices">
      <label class="month-choice">
        <span class="choice-label">{{ t('recordsMonthChoice') }}</span>
        <select class="select" :value="month ?? ''" data-test="pick-month" @change="pickMonth">
          <option value="">{{ t('recordsAllMonths') }}</option>
          <option v-for="(name, index) in monthNames" :key="name" :value="index + 1">
            {{ name }}
          </option>
        </select>
      </label>
      <FieldChoice v-model="field" />
    </div>

    <ConnectionFailed v-if="failed" />

    <template v-else-if="records && fieldRecords">
      <section class="card stack">
        <div class="pair">
          <RankTable
            name="warm"
            :title="t('recordsWarm')"
            :columns="[t('recordsValue')]"
            :rows="valueRows(fieldRecords.warm)"
          />
          <RankTable
            name="cold"
            :title="t('recordsCold')"
            :columns="[t('recordsValue')]"
            :rows="valueRows(fieldRecords.cold)"
          />
        </div>
        <p class="unit-note" data-test="basis">
          {{ basis(fieldRecords.n) }} {{ t('recordsTies') }} {{ t('unitNote') }}
        </p>
      </section>

      <div class="pair">
        <section class="card stack">
          <RankTable
            name="range"
            :title="t('recordsRangeTitle')"
            :columns="[t('recordsRange'), t('columnMin'), t('columnMax')]"
            :rows="rangeRows"
          />
          <p class="unit-note">{{ basis(records.range.n) }}</p>
        </section>

        <section class="card stack">
          <h2 class="section-title">{{ t('recordsJumpsTitle') }}</h2>
          <p>{{ t('recordsJumpsHint') }}</p>
          <RankTable
            name="rises"
            :title="t('recordsRises')"
            :columns="[t('recordsJumpFrom'), t('recordsValue'), t('recordsJump')]"
            :rows="jumpRows(records.jumps.rises)"
          />
          <RankTable
            name="drops"
            :title="t('recordsDrops')"
            :columns="[t('recordsJumpFrom'), t('recordsValue'), t('recordsJump')]"
            :rows="jumpRows(records.jumps.drops)"
          />
        </section>
      </div>
    </template>
    <ExportBar />
  </div>
</template>

<style scoped>
.choices {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-16) var(--space-32);
  align-items: flex-end;
}

.month-choice {
  display: flex;
  flex-direction: column;
  gap: var(--space-8);
}

.choice-label {
  font-weight: 700;
}

/* Nebeneinander nur, wenn jede Tabelle mindestens 30rem bekommt. */
.pair {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 30rem), 1fr));
  gap: var(--space-24);
  align-items: start;
}

.pair > * {
  min-width: 0;
}
</style>
