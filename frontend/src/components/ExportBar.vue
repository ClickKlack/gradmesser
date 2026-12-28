<script setup lang="ts">
import { ref } from 'vue';
import { downloadTables } from '../api/export';
import { deliverFile } from '../export/file-delivery';
import { fileStem, readTables } from '../export/table-export';
import { t } from '../i18n';
import NavIcon from './NavIcon.vue';

/**
 * Knopfzeile unter einer Auswertung (SPEC 8): „Als Excel“ speichert genau die
 * angezeigten Tabellen, „Drucken“ öffnet die Druckansicht für A4 oder PDF.
 * Titel und Tabellen liest sie aus der Seite, in der sie steht.
 */
withDefaults(defineProps<{ excel?: boolean }>(), { excel: true });

const element = ref<HTMLElement | null>(null);
const state = ref<'working' | 'failed' | null>(null);

function page(): HTMLElement | null {
  return element.value?.closest<HTMLElement>('.page') ?? null;
}

async function saveExcel(): Promise<void> {
  const root = page();
  const title = root?.querySelector('h1')?.textContent?.trim() || t('exportTitle');
  const tables = root === null ? [] : readTables(root, t('exportTableFallback'));
  // Zeigt die Seite Daten Dritter, gehört ihre Quelle mit in die Datei (SPEC 7.5).
  const source = root?.querySelector('[data-export-source]')?.textContent?.trim() || null;
  if (tables.length === 0) {
    state.value = 'failed';
    return;
  }
  state.value = 'working';
  try {
    await deliverFile(await downloadTables(title, fileStem(title), tables, source));
    state.value = null;
  } catch {
    state.value = 'failed';
  }
}

function print(): void {
  window.print();
}
</script>

<template>
  <div ref="element" class="export-bar" role="group" :aria-label="t('exportBarLabel')">
    <div class="export-buttons">
      <button
        v-if="excel"
        type="button"
        class="button button--small"
        data-test="export-excel"
        :disabled="state === 'working'"
        @click="saveExcel"
      >
        <NavIcon name="excel" />
        {{ t('exportExcel') }}
      </button>
      <button type="button" class="button button--small" data-test="export-print" @click="print">
        <NavIcon name="print" />
        {{ t('exportPrint') }}
      </button>
    </div>
    <p v-if="state" role="status" data-test="export-state">
      {{ state === 'working' ? t('exportWorking') : t('exportFailed') }}
    </p>
  </div>
</template>

<style scoped>
.export-bar {
  display: flex;
  flex-direction: column;
  gap: var(--space-8);
}

.export-buttons {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-12);
}
</style>
