<script setup lang="ts">
import { failureKey, hiddenWhileUpdating } from '../updating';
import { onMounted, ref } from 'vue';
import { ApiError, api } from '../api/client';
import { fetchStation, saveStation, type StationStatus } from '../api/station';
import { formatCount, formatLongDate } from '../format';
import { t } from '../i18n';
import type { TextKey } from '../locales/de';

/** Wetterstation für den Vergleich eintragen (SPEC 7.5). Den Rest erledigt der Cron. */
const station = ref<StationStatus | null>(null);
const editing = ref(false);
const input = ref('');
const reportInput = ref('');
const busy = ref(false);
const error = ref<TextKey | null>(null);

onMounted(async () => {
  try {
    station.value = await fetchStation(api);
  } catch {
    error.value = 'connectionFailed';
  }
});

function edit(): void {
  input.value = station.value?.station_id ?? '';
  reportInput.value = station.value?.weather_report_id ?? '';
  editing.value = true;
  error.value = null;
}

async function save(): Promise<void> {
  const value = input.value.trim();
  const report = reportInput.value.trim().toUpperCase();
  if (value !== '' && !/^\d{1,5}$/.test(value)) {
    error.value = 'stationIdInvalid';
    return;
  }
  if (report !== '' && !/^[A-Z0-9_]{5}$/.test(report)) {
    error.value = 'stationReportInvalid';
    return;
  }
  busy.value = true;
  try {
    station.value = await saveStation(api, value, report);
    editing.value = false;
    error.value = null;
  } catch (exception) {
    error.value = saveFailure(exception);
  } finally {
    busy.value = false;
  }
}

function saveFailure(exception: unknown): TextKey {
  if (exception instanceof ApiError && exception.code === 'station_id_invalid') {
    return 'stationIdInvalid';
  }
  if (exception instanceof ApiError && exception.code === 'weather_report_id_invalid') {
    return 'stationReportInvalid';
  }
  return failureKey(exception);
}
</script>

<template>
  <section class="card stack" data-test="station">
    <h2 class="section-title">{{ t('stationTitle') }}</h2>
    <p>{{ t('stationHint') }}</p>
    <template v-if="station && !editing">
      <p v-if="station.station_id === null">{{ t('stationNone') }}</p>
      <template v-else>
        <p>
          <strong>
            {{
              t('stationCurrent', {
                id: station.station_id,
                name: station.station_name ?? t('stationNameFollows'),
              })
            }}
          </strong>
        </p>
        <p v-if="station.pending" data-test="station-pending">{{ t('stationPending') }}</p>
        <template v-else>
          <p v-if="station.first_daily && station.last_daily">
            {{
              t('stationDaily', {
                count: formatCount(station.daily),
                first: formatLongDate(station.first_daily),
                last: formatLongDate(station.last_daily),
              })
            }}
          </p>
          <p>{{ t('stationHourly', { count: formatCount(station.hourly) }) }}</p>
        </template>
        <p data-test="station-report">
          {{
            station.weather_report_id === null
              ? t('stationReportNone')
              : t('stationReportCurrent', { id: station.weather_report_id })
          }}
        </p>
      </template>
      <button type="button" class="button button--small" @click="edit">
        {{ t(station.station_id === null ? 'stationAdd' : 'stationChange') }}
      </button>
    </template>
    <form v-if="editing" class="stack" @submit.prevent="save">
      <label class="field">
        <span class="field-label">{{ t('stationIdLabel') }}</span>
        <input
          v-model="input"
          class="text-input"
          type="text"
          inputmode="numeric"
          maxlength="5"
          autocomplete="off"
        />
      </label>
      <p>{{ t('stationEmptyHint') }}</p>
      <label class="field">
        <span class="field-label">{{ t('stationReportLabel') }}</span>
        <input
          v-model="reportInput"
          class="text-input"
          type="text"
          maxlength="5"
          autocomplete="off"
          autocapitalize="characters"
          data-test="station-report-input"
        />
      </label>
      <p>{{ t('stationReportHint') }}</p>
      <div class="actions">
        <button type="button" class="button button--secondary" @click="editing = false">
          {{ t('stationCancel') }}
        </button>
        <button type="submit" class="button button--primary" :disabled="busy">
          {{ t('stationSave') }}
        </button>
      </div>
    </form>
    <p>{{ t('stationSource') }}</p>
    <p v-if="error && !hiddenWhileUpdating(error)" class="notice" role="alert">{{ t(error) }}</p>
  </section>
</template>

<style scoped>
.actions {
  display: flex;
  gap: var(--space-12);
}

.actions .button {
  flex: 1;
}
</style>
