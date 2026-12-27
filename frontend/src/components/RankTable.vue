<script setup lang="ts">
import { formatShortDate } from '../format';
import { t } from '../i18n';

/** Eine Zeile einer Rangliste; die ganze Zeile führt zum Stichtag. */
export interface RankRow {
  key: string;
  rank: number;
  date: string;
  cells: string[];
}

defineProps<{ title: string; columns: string[]; rows: RankRow[]; name: string }>();
</script>

<template>
  <section class="rank-table stack" :data-test="name">
    <h3 class="rank-title">{{ title }}</h3>
    <p v-if="rows.length === 0">{{ t('recordsNone') }}</p>
    <table v-else class="data-table">
      <thead>
        <tr>
          <th scope="col">{{ t('recordsRank') }}</th>
          <th scope="col">{{ t('recordsDate') }}</th>
          <th v-for="column in columns" :key="column" scope="col">{{ column }}</th>
          <th scope="col" data-export="skip">
            <span class="visually-hidden">{{ t('dayOpen') }}</span>
          </th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in rows" :key="row.key" class="link-row">
          <td>{{ row.rank }}.</td>
          <th scope="row">
            <RouterLink :to="`/day/${row.date}`">{{ formatShortDate(row.date) }}</RouterLink>
          </th>
          <td v-for="(cell, index) in row.cells" :key="index">{{ cell }}</td>
          <td class="row-chevron" aria-hidden="true">›</td>
        </tr>
      </tbody>
    </table>
  </section>
</template>

<style scoped>
.rank-title {
  margin: 0;
  font-size: 1.375rem;
}
</style>
