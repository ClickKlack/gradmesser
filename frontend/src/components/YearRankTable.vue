<script setup lang="ts">
import { t } from '../i18n';

/** Eine Zeile einer Jahresrangliste; die ganze Zeile führt weiter. */
export interface YearRankRow {
  rank: number;
  year: number;
  to: string;
  cells: string[];
}

defineProps<{ columns: string[]; rows: YearRankRow[]; name: string }>();
</script>

<template>
  <p v-if="rows.length === 0" :data-test="name">{{ t('rankingNone') }}</p>
  <table v-else class="data-table" :data-test="name">
    <thead>
      <tr>
        <th scope="col">{{ t('recordsRank') }}</th>
        <th scope="col">{{ t('trendYearColumn') }}</th>
        <th v-for="column in columns" :key="column" scope="col">{{ column }}</th>
        <th scope="col" data-export="skip">
          <span class="visually-hidden">{{ t('dayOpen') }}</span>
        </th>
      </tr>
    </thead>
    <tbody>
      <tr v-for="row in rows" :key="row.year" class="link-row">
        <td>{{ row.rank }}.</td>
        <th scope="row">
          <RouterLink :to="row.to">{{ row.year }}</RouterLink>
        </th>
        <td v-for="(cell, index) in row.cells" :key="index">{{ cell }}</td>
        <td class="row-chevron" aria-hidden="true">›</td>
      </tr>
    </tbody>
  </table>
</template>
