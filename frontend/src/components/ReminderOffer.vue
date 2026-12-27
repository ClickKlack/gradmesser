<script setup lang="ts">
import { failureKey } from '../updating';
import { onMounted, ref } from 'vue';
import { api } from '../api/client';
import { fetchSettings } from '../api/settings';
import { t } from '../i18n';
import type { TextKey } from '../locales/de';
import { enablePush, markPushSynced, pushSupport, pushSynced, syncPush } from '../push-device';
import { dismissReminderOffer, offerReminder, reminderOffered } from '../reminder-offer';
import { currentSession } from '../session';

/**
 * Einmaliges Angebot auf der Startseite (SPEC 5.7). Es erscheint nur, wenn das
 * Einschalten hier überhaupt möglich ist und noch nicht geschehen ist. Beim
 * ersten Öffnen gleicht es außerdem die Anmeldung mit dem Server ab; ist sie
 * abgelaufen, kommt das Angebot wieder.
 */
const publicKey = ref<string | null>(null);
const busy = ref(false);
const message = ref<TextKey | null>(null);

onMounted(async () => {
  const support = pushSupport();
  if (
    currentSession.value?.user.role !== 'recorder' ||
    (support !== 'default' && support !== 'granted')
  ) {
    return;
  }
  const sync = support === 'granted' && !pushSynced();
  if (!sync && !reminderOffered()) {
    return;
  }
  try {
    const settings = await fetchSettings(api);
    const subscribed = sync ? await synced(settings.push.subscribed) : settings.push.subscribed;
    if (!reminderOffered()) {
      return;
    }
    if (subscribed) {
      dismissReminderOffer();
    } else {
      publicKey.value = settings.push.public_key;
    }
  } catch {
    // Ohne Netz kein Angebot; es kommt beim nächsten Öffnen wieder.
  }
});

/** Ob nach dem Abgleich eine Anmeldung besteht. */
async function synced(serverSubscribed: boolean): Promise<boolean> {
  markPushSynced();
  if ((await syncPush(serverSubscribed)) === 'lost') {
    offerReminder();
    return false;
  }
  return serverSubscribed;
}

async function enable(key: string): Promise<void> {
  busy.value = true;
  try {
    const result = await enablePush(key);
    dismissReminderOffer();
    publicKey.value = null;
    message.value =
      result.kind === 'enabled'
        ? result.test === 'sent'
          ? 'reminderTestSent'
          : 'reminderTestFailed'
        : result.kind === 'denied'
          ? 'reminderDenied'
          : 'reminderUnavailable';
  } catch (error) {
    message.value = failureKey(error);
  } finally {
    busy.value = false;
  }
}

function later(): void {
  dismissReminderOffer();
  publicKey.value = null;
}
</script>

<template>
  <section v-if="publicKey" class="card stack" data-test="reminder-offer">
    <h2 class="section-title">{{ t('reminderOfferTitle') }}</h2>
    <p>{{ t('reminderOfferText') }}</p>
    <button
      type="button"
      class="button button--primary"
      :disabled="busy"
      @click="enable(publicKey)"
    >
      {{ t('reminderEnable') }}
    </button>
    <button type="button" class="button button--small" @click="later">
      {{ t('reminderOfferLater') }}
    </button>
    <!-- Bei einem Verbindungsfehler bleibt das Angebot stehen, damit es ein zweites Mal geht. -->
    <p v-if="message" class="notice" role="alert">{{ t(message) }}</p>
  </section>
  <p v-else-if="message" class="card" role="status" data-test="reminder-offer-result">
    {{ t(message) }}
  </p>
</template>
