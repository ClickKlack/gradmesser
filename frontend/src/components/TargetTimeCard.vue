<script setup lang="ts">
import { failureKey, hiddenWhileUpdating } from '../updating';
import { onMounted, ref } from 'vue';
import { ApiError, api } from '../api/client';
import { fetchSettings, saveTargetTime } from '../api/settings';
import { t } from '../i18n';
import type { TextKey } from '../locales/de';

/** Ablesezeit anzeigen und ändern (SPEC 5.1). */
const targetTime = ref<string | null>(null);
const editing = ref(false);
const input = ref('');
const busy = ref(false);
const error = ref<TextKey | null>(null);
const saved = ref(false);

onMounted(async () => {
  try {
    targetTime.value = (await fetchSettings(api)).target_time;
  } catch {
    error.value = 'connectionFailed';
  }
});

function edit(): void {
  input.value = targetTime.value ?? '';
  editing.value = true;
  saved.value = false;
  error.value = null;
}

async function save(): Promise<void> {
  if (!/^\d{2}:\d{2}$/.test(input.value)) {
    error.value = 'targetTimeInvalid';
    return;
  }
  busy.value = true;
  try {
    targetTime.value = (await saveTargetTime(api, input.value)).target_time;
    editing.value = false;
    saved.value = true;
    error.value = null;
  } catch (exception) {
    error.value =
      exception instanceof ApiError && exception.code === 'target_time_invalid'
        ? 'targetTimeInvalid'
        : failureKey(exception);
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <section class="card stack" data-test="target-time">
    <h2 class="section-title">{{ t('targetTimeTitle') }}</h2>
    <p v-if="targetTime && !editing" class="target-value">
      {{ t('targetTimeValue', { time: targetTime }) }}
    </p>
    <p>{{ t('targetTimeHint') }}</p>
    <form v-if="editing" class="stack" @submit.prevent="save">
      <label class="field">
        <span class="field-label">{{ t('targetTimeTitle') }}</span>
        <input v-model="input" class="text-input" type="time" step="300" />
      </label>
      <div class="actions">
        <button type="button" class="button button--secondary" @click="editing = false">
          {{ t('targetTimeCancel') }}
        </button>
        <button type="submit" class="button button--primary" :disabled="busy">
          {{ t('targetTimeSave') }}
        </button>
      </div>
    </form>
    <button v-else-if="targetTime" type="button" class="button button--small" @click="edit">
      {{ t('targetTimeChange') }}
    </button>
    <p v-if="saved" role="status">{{ t('targetTimeSaved') }}</p>
    <p v-if="error && !hiddenWhileUpdating(error)" class="notice" role="alert">{{ t(error) }}</p>
  </section>
</template>

<style scoped>
.target-value {
  font-size: 2rem;
  font-weight: 700;
  color: var(--color-primary);
  font-variant-numeric: tabular-nums;
}

.actions {
  display: flex;
  gap: var(--space-12);
}

.actions .button {
  flex: 1;
}
</style>
