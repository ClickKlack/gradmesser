<script setup lang="ts">
import { failureKey, hiddenWhileUpdating } from '../updating';
import { computed, onMounted, ref } from 'vue';
import { ApiError, api } from '../api/client';
import {
  fetchSettings,
  saveReminderPreferences,
  type ReminderPreferences,
  type Settings,
} from '../api/settings';
import { t } from '../i18n';
import type { TextKey } from '../locales/de';
import { disablePush, enablePush, pushSupport, type PushSupport } from '../push-device';
import { dismissReminderOffer } from '../reminder-offer';
import { currentSession } from '../session';

/** Erinnerung ein- und ausschalten und Zeiten einstellen (SPEC 5.7). */
// Im Takt des Crons (SPEC 9a), sonst läge kein Lauf im Fenster vor der Ablesezeit.
const LEAD_OPTIONS = [15, 30, 45, 60];

const settings = ref<Settings | null>(null);
const support = ref<PushSupport>(pushSupport());
const form = ref<ReminderPreferences | null>(null);
const busy = ref(false);
const message = ref<{ key: TextKey; alert: boolean } | null>(null);
const saved = ref(false);
const failed = ref<TextKey | null>(null);

const isRecorder = computed(() => currentSession.value?.user.role === 'recorder');

onMounted(async () => {
  try {
    settings.value = await fetchSettings(api);
    form.value = { ...settings.value.reminders };
  } catch {
    failed.value = 'connectionFailed';
  }
});

function setSubscribed(subscribed: boolean): void {
  if (settings.value !== null) {
    settings.value = { ...settings.value, push: { ...settings.value.push, subscribed } };
  }
}

const TEST_TEXTS: Record<string, { key: TextKey; alert: boolean }> = {
  sent: { key: 'reminderTestSent', alert: false },
  failed: { key: 'reminderTestFailed', alert: true },
  expired: { key: 'reminderTestExpired', alert: true },
};

async function enable(): Promise<void> {
  const publicKey = settings.value?.push.public_key;
  if (publicKey == null) {
    return;
  }
  busy.value = true;
  message.value = null;
  try {
    const result = await enablePush(publicKey);
    support.value = pushSupport();
    if (result.kind === 'enabled') {
      dismissReminderOffer();
      setSubscribed(result.test !== 'expired');
      message.value = TEST_TEXTS[result.test ?? 'sent'] ?? null;
    } else {
      message.value = {
        key: result.kind === 'denied' ? 'reminderDenied' : 'reminderUnavailable',
        alert: true,
      };
    }
  } catch (error) {
    message.value = { key: failureKey(error), alert: true };
  } finally {
    busy.value = false;
  }
}

async function disable(): Promise<void> {
  busy.value = true;
  message.value = null;
  try {
    await disablePush();
    setSubscribed(false);
    message.value = { key: 'reminderDisabled', alert: false };
  } catch (error) {
    message.value = { key: failureKey(error), alert: true };
  } finally {
    busy.value = false;
  }
}

async function save(): Promise<void> {
  if (form.value === null) {
    return;
  }
  saved.value = false;
  failed.value = null;
  try {
    settings.value = await saveReminderPreferences(api, form.value);
    form.value = { ...settings.value.reminders };
    saved.value = true;
  } catch (exception) {
    failed.value =
      exception instanceof ApiError && exception.code === 'reminder_after_time_invalid'
        ? 'reminderAfterTimeInvalid'
        : failureKey(exception);
  }
}
</script>

<template>
  <section class="card stack" data-test="reminder">
    <h2 class="section-title">{{ t('reminderTitle') }}</h2>
    <template v-if="settings">
      <p>{{ t('reminderIntro') }}</p>
      <p v-if="settings.push.public_key === null" class="notice">
        {{ t('reminderNotConfigured') }}
      </p>
      <p v-else-if="!isRecorder">{{ t('reminderAdminHint') }}</p>
      <p v-else-if="support === 'unsupported'" class="notice">{{ t('reminderUnsupported') }}</p>
      <p v-else-if="support === 'denied'" class="notice">{{ t('reminderDenied') }}</p>
      <template v-else-if="settings.push.subscribed">
        <p data-test="reminder-state">{{ t('reminderOn') }}</p>
        <button type="button" class="button button--secondary" :disabled="busy" @click="disable">
          {{ t('reminderDisable') }}
        </button>
      </template>
      <button v-else type="button" class="button button--primary" :disabled="busy" @click="enable">
        {{ t('reminderEnable') }}
      </button>
      <p
        v-if="message && !hiddenWhileUpdating(message.key)"
        :class="{ notice: message.alert }"
        :role="message.alert ? 'alert' : 'status'"
      >
        {{ t(message.key) }}
      </p>

      <form v-if="form" class="stack" data-test="reminder-times" @submit.prevent="save">
        <h3 class="field-label">{{ t('reminderTimesTitle') }}</h3>
        <label class="check-row">
          <input v-model="form.before_enabled" type="checkbox" data-test="before-enabled" />
          {{ t('reminderBeforeLabel') }}
        </label>
        <label v-if="form.before_enabled" class="field">
          <span>{{ t('reminderLeadLabel') }}</span>
          <select v-model.number="form.lead_minutes" class="select" data-test="lead-minutes">
            <option v-for="minutes in LEAD_OPTIONS" :key="minutes" :value="minutes">
              {{ t('reminderLeadOption', { minutes: String(minutes) }) }}
            </option>
          </select>
        </label>
        <label class="check-row">
          <input v-model="form.after_enabled" type="checkbox" data-test="after-enabled" />
          {{ t('reminderAfterLabel') }}
        </label>
        <label v-if="form.after_enabled" class="field">
          <span>{{ t('reminderAfterTimeLabel') }}</span>
          <input
            v-model="form.after_time"
            class="text-input"
            type="time"
            min="12:00"
            max="20:45"
            step="900"
            data-test="after-time"
          />
        </label>
        <button type="submit" class="button button--secondary">{{ t('reminderSave') }}</button>
        <p v-if="saved" role="status">{{ t('reminderSaved') }}</p>
      </form>
    </template>
    <p v-if="failed && !hiddenWhileUpdating(failed)" class="notice" role="alert">{{ t(failed) }}</p>
  </section>
</template>
