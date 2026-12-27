<script setup lang="ts">
import { failureKey, hiddenWhileUpdating } from '../updating';
import { onMounted, ref } from 'vue';
import { ApiError, api } from '../api/client';
import { fetchSettings, saveReportRecipient } from '../api/settings';
import { t } from '../i18n';
import type { TextKey } from '../locales/de';

/** Mailadresse für die Monatsliste; Ableser und Admin dürfen sie ändern (SPEC 9.2). */
const emit = defineEmits<{ saved: [recipient: string | null] }>();

const input = ref('');
const loaded = ref(false);
const busy = ref(false);
const message = ref<{ key: TextKey; alert: boolean } | null>(null);

onMounted(async () => {
  try {
    input.value = (await fetchSettings(api)).report_recipient ?? '';
    loaded.value = true;
  } catch {
    message.value = { key: 'connectionFailed', alert: true };
  }
});

async function save(): Promise<void> {
  busy.value = true;
  message.value = null;
  try {
    const value = input.value.trim();
    const recipient = (await saveReportRecipient(api, value === '' ? null : value))
      .report_recipient;
    input.value = recipient ?? '';
    message.value = {
      key: recipient === null ? 'reportRecipientCleared' : 'reportRecipientSaved',
      alert: false,
    };
    emit('saved', recipient);
  } catch (error) {
    const invalid = error instanceof ApiError && error.code === 'report_recipient_invalid';
    message.value = { key: invalid ? 'reportRecipientInvalid' : failureKey(error), alert: true };
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <form class="stack" data-test="report-recipient" @submit.prevent="save">
    <label class="field">
      <span class="field-label">{{ t('reportRecipientLabel') }}</span>
      <input
        v-model="input"
        class="text-input"
        type="email"
        autocomplete="email"
        :disabled="!loaded"
        data-test="report-recipient-input"
      />
    </label>
    <button type="submit" class="button button--secondary" :disabled="!loaded || busy">
      {{ t('reportRecipientSave') }}
    </button>
    <p
      v-if="message && !hiddenWhileUpdating(message.key)"
      :class="{ notice: message.alert }"
      :role="message.alert ? 'alert' : 'status'"
    >
      {{ t(message.key) }}
    </p>
  </form>
</template>
