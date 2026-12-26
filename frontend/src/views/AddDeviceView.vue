<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { api, ApiError } from '../api/client';
import {
  cancelOwnPairingCode,
  createOwnPairingCode,
  fetchOwnPairingStatus,
  type PairingCode,
} from '../api/devices';
import PageHeader from '../components/PageHeader.vue';
import PairingCodePanel from '../components/PairingCodePanel.vue';
import QrCode from '../components/QrCode.vue';
import { t } from '../i18n';
import type { TextKey } from '../locales/de';
import { watchPairing } from '../pairing-watch';

type State =
  | { kind: 'loading' }
  | { kind: 'failed'; text: TextKey }
  | { kind: 'active'; code: PairingCode }
  | { kind: 'gone' }
  | { kind: 'done'; label: string };

const state = ref<State>({ kind: 'loading' });
const address = window.location.origin;
let stopWatching: (() => void) | null = null;

// Der Code steht nur im Fragment, damit er in keinem Server-Log landet (SPEC 11).
const qrText = computed(() =>
  state.value.kind === 'active' ? `${address}/pair#code=${state.value.code.code}` : '',
);

async function create(): Promise<void> {
  state.value = { kind: 'loading' };
  try {
    const code = await createOwnPairingCode(api);
    state.value = { kind: 'active', code };
    stopWatching?.();
    stopWatching = watchPairing(
      () => fetchOwnPairingStatus(api),
      code.id,
      (outcome) => {
        state.value =
          outcome.kind === 'used' ? { kind: 'done', label: outcome.label } : { kind: 'gone' };
      },
    );
  } catch (caught) {
    const limit = caught instanceof ApiError && caught.code === 'device_limit_reached';
    state.value = { kind: 'failed', text: limit ? 'addDeviceLimit' : 'addDeviceOffline' };
  }
}

function expire(): void {
  stopWatching?.();
  state.value = { kind: 'gone' };
}

async function cancel(): Promise<void> {
  stopWatching?.();
  state.value = { kind: 'gone' };
  try {
    await cancelOwnPairingCode(api);
  } catch {
    // Ohne Netz läuft der Code nach 15 Minuten von selbst ab.
  }
}

onMounted(create);

onUnmounted(() => {
  stopWatching?.();
  // Wer die Seite verlässt, braucht den Code nicht mehr; offen lassen wäre unnötig.
  if (state.value.kind === 'active') {
    void cancelOwnPairingCode(api).catch(() => undefined);
  }
});
</script>

<template>
  <div class="page">
    <PageHeader :title="t('addDeviceTitle')" back-to="/settings" />

    <p v-if="state.kind === 'failed'" class="notice" role="alert">{{ t(state.text) }}</p>

    <template v-else-if="state.kind === 'active'">
      <section class="card stack">
        <p>{{ t('addDeviceAddress') }}</p>
        <p class="address" data-test="address">{{ address }}</p>
        <p>{{ t('addDeviceCode') }}</p>
        <PairingCodePanel
          :code="state.code.code"
          :expires-in-seconds="state.code.expires_in_seconds"
          @expired="expire"
        />
      </section>
      <section class="card stack">
        <p>{{ t('addDeviceQr') }}</p>
        <QrCode :text="qrText" :label="t('addDeviceQrLabel')" />
      </section>
      <button type="button" class="button button--secondary" @click="cancel">
        {{ t('adminCancelCode') }}
      </button>
    </template>

    <template v-else-if="state.kind === 'gone'">
      <p class="notice" role="alert">{{ t('codeGone') }}</p>
      <button type="button" class="button button--primary" @click="create">
        {{ t('adminNewCode') }}
      </button>
    </template>

    <template v-else-if="state.kind === 'done'">
      <p class="card done" role="status">{{ t('deviceAdded', { label: state.label }) }}</p>
      <RouterLink to="/settings" class="button button--primary">{{
        t('addDeviceDone')
      }}</RouterLink>
    </template>
  </div>
</template>

<style scoped>
.address {
  font-size: 1.5rem;
  font-weight: 700;
  overflow-wrap: anywhere;
}

.done {
  font-size: 1.5rem;
  font-weight: 700;
}
</style>
