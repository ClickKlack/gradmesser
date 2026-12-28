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
  editing.value = true;
  error.value = null;
}

async function save(): Promise<void> {
  const value = input.value.trim();
  if (value !== '' && !/^\d{1,5}$/.test(value)) {
    error.value = 'stationIdInvalid';
    return;
  }
  busy.value = true;
  try {
    station.value = await saveStation(api, value);
    editing.value = false;
    error.value = null;
  } catch (exception) {
    error.value =
      exception instanceof ApiError && exception.code === 'station_id_invalid'
        ? 'stationIdInvalid'
        : failureKey(exception);
  } finally {
    busy.value = false;
  }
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
