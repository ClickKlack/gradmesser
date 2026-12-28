<script setup lang="ts">
import type { ReadingField } from '../api/history';
import { t } from '../i18n';
import { showStation } from '../station-view';

/**
 * Schalter „Wetterstation einblenden“ mit Hilfetext und Quelle (SPEC 7.5). Beim
 * Stichtagswert erklärt ein Hinweis, warum die Linie nur stellenweise erscheint:
 * Ohne bekannte Ablesezeit gibt es keinen Stundenwert zum Vergleich.
 */
defineProps<{ field: ReadingField }>();
</script>

<template>
  <div class="stack station-toggle" data-test="station-toggle">
    <label class="check-row">
      <input v-model="showStation" type="checkbox" data-test="show-station" />
      {{ t('stationShow') }}
    </label>
    <div v-if="showStation" class="chart-notes">
      <p data-test="station-help">{{ t('stationHelp') }}</p>
      <p v-if="field === 'current'" data-test="station-time-hint">{{ t('stationTimeHint') }}</p>
      <p class="chart-source" data-test="station-source" data-export-source>
        {{ t('stationComparisonSource') }}
      </p>
    </div>
  </div>
</template>
