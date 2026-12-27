<script setup lang="ts">
import { ref } from 'vue';
import { downloadAllData } from '../api/export';
import { deliverFile } from '../export/file-delivery';
import { t } from '../i18n';
import NavIcon from './NavIcon.vue';

/** Vollständige Daten für Umzug und Sicherung, nur für den Admin (SPEC 8). */
const state = ref<'working' | 'failed' | null>(null);

async function download(): Promise<void> {
  state.value = 'working';
  try {
    await deliverFile(await downloadAllData());
    state.value = null;
  } catch {
    state.value = 'failed';
  }
}
</script>

<template>
  <section class="card stack">
    <h2 class="section-title">{{ t('adminDataTitle') }}</h2>
    <p>{{ t('adminDataHint') }}</p>
    <button
      type="button"
      class="button button--secondary"
      data-test="data-export"
      :disabled="state === 'working'"
      @click="download"
    >
      <NavIcon name="export" />
      {{ t('adminDataDownload') }}
    </button>
    <p v-if="state" role="status" data-test="data-export-state">
      {{ state === 'working' ? t('exportWorking') : t('exportFailed') }}
    </p>
  </section>
</template>
