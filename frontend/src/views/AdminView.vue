<script setup lang="ts">
import ConnectionFailed from '../components/ConnectionFailed.vue';
import { onMounted, onUnmounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import {
  cancelPairingCode,
  createPairingCode,
  fetchPairingStatus,
  fetchRecorders,
  type Recorder,
} from '../api/admin';
import { api } from '../api/client';
import {
  fetchAllDevices,
  revokeDevice,
  type AdminDeviceInfo,
  type PairingCode,
} from '../api/devices';
import { logout } from '../api/session';
import PageHeader from '../components/PageHeader.vue';
import PairingCodePanel from '../components/PairingCodePanel.vue';
import DataExportCard from '../components/DataExportCard.vue';
import MailCard from '../components/MailCard.vue';
import ReportCard from '../components/ReportCard.vue';
import StationCard from '../components/StationCard.vue';
import TasksCard from '../components/TasksCard.vue';
import { formatTimestampDate } from '../format';
import { t } from '../i18n';
import { watchPairing } from '../pairing-watch';
import { setSession } from '../session';

type CodeState =
  | { kind: 'active'; recorder: Recorder; code: PairingCode }
  | { kind: 'gone'; recorder: Recorder }
  | { kind: 'done'; recorder: Recorder; label: string };

const router = useRouter();
const recorders = ref<Recorder[] | null>(null);
const devices = ref<AdminDeviceInfo[]>([]);
const codeState = ref<CodeState | null>(null);
const confirmRevoke = ref<number | null>(null);
const failed = ref(false);
let stopWatching: (() => void) | null = null;

async function loadDevices(): Promise<void> {
  devices.value = await fetchAllDevices(api);
}

async function create(recorder: Recorder): Promise<void> {
  failed.value = false;
  try {
    const code = await createPairingCode(api, recorder.id);
    codeState.value = { kind: 'active', recorder, code };
    stopWatching?.();
    stopWatching = watchPairing(
      () => fetchPairingStatus(api, recorder.id),
      code.id,
      (outcome) => {
        codeState.value =
          outcome.kind === 'used'
            ? { kind: 'done', recorder, label: outcome.label }
            : { kind: 'gone', recorder };
        void loadDevices().catch(() => undefined);
      },
    );
  } catch {
    failed.value = true;
  }
}

function expire(): void {
  stopWatching?.();
  if (codeState.value !== null) {
    codeState.value = { kind: 'gone', recorder: codeState.value.recorder };
  }
}

async function cancel(): Promise<void> {
  if (codeState.value === null) {
    return;
  }
  const { recorder } = codeState.value;
  stopWatching?.();
  codeState.value = null;
  try {
    await cancelPairingCode(api, recorder.id);
  } catch {
    failed.value = true;
  }
}

async function revoke(id: number): Promise<void> {
  try {
    await revokeDevice(api, id);
    devices.value = devices.value.filter((device) => device.id !== id);
    confirmRevoke.value = null;
  } catch {
    failed.value = true;
  }
}

async function signOut(): Promise<void> {
  try {
    await logout(api);
  } finally {
    setSession(null);
    await router.push({ name: 'pair' });
  }
}

function lastUsed(device: AdminDeviceInfo): string {
  return device.last_used_at === null
    ? t('devicesNeverUsed')
    : t('devicesLastUsed', { date: formatTimestampDate(device.last_used_at) });
}

onMounted(async () => {
  try {
    recorders.value = await fetchRecorders(api);
    await loadDevices();
  } catch {
    failed.value = true;
  }
});

onUnmounted(() => stopWatching?.());
</script>

<template>
  <div class="page">
    <PageHeader :title="t('adminTitle')" back-to="/settings" />

    <ConnectionFailed v-if="failed" />

    <section v-if="codeState" class="card stack">
      <h2 class="section-title">
        {{ t('adminCodeFor', { name: codeState.recorder.display_name }) }}
      </h2>
      <template v-if="codeState.kind === 'active'">
        <PairingCodePanel
          :code="codeState.code.code"
          :expires-in-seconds="codeState.code.expires_in_seconds"
          @expired="expire"
        />
        <p>{{ t('adminCodeHint') }}</p>
        <button type="button" class="button button--secondary" @click="cancel">
          {{ t('adminCancelCode') }}
        </button>
      </template>
      <template v-else-if="codeState.kind === 'gone'">
        <p class="notice" role="alert">{{ t('codeGone') }}</p>
        <button type="button" class="button button--secondary" @click="create(codeState.recorder)">
          {{ t('adminNewCode') }}
        </button>
      </template>
      <template v-else>
        <p role="status">{{ t('deviceAdded', { label: codeState.label }) }}</p>
        <button type="button" class="button button--secondary" @click="codeState = null">
          {{ t('addDeviceDone') }}
        </button>
      </template>
    </section>

    <template v-else-if="recorders">
      <p v-if="recorders.length === 0" class="card">{{ t('adminNoUsers') }}</p>
      <section v-for="recorder in recorders" :key="recorder.id" class="card stack">
        <h2 class="section-title">{{ recorder.display_name }}</h2>
        <button type="button" class="button button--secondary" @click="create(recorder)">
          {{ t('adminCreateCode') }}
        </button>
      </section>
    </template>

    <section v-if="devices.length > 0" class="card stack">
      <h2 class="section-title">{{ t('adminDevicesTitle') }}</h2>
      <div v-for="device in devices" :key="device.id" class="device" data-test="admin-device">
        <p>
          <strong>{{ device.user.display_name }}: {{ device.label }}</strong>
          <span v-if="device.current"> ({{ t('devicesCurrent') }})</span>
        </p>
        <p>{{ lastUsed(device) }}</p>
        <div v-if="confirmRevoke === device.id" class="stack">
          <p class="notice" role="alert">
            {{ t('adminRevokeQuestion', { label: device.label, name: device.user.display_name }) }}
          </p>
          <button type="button" class="button button--secondary" @click="revoke(device.id)">
            {{ t('adminRevokeConfirm') }}
          </button>
          <button type="button" class="button button--small" @click="confirmRevoke = null">
            {{ t('devicesCancel') }}
          </button>
        </div>
        <button
          v-else-if="!device.current"
          type="button"
          class="button button--small"
          @click="confirmRevoke = device.id"
        >
          {{ t('adminRevoke') }}
        </button>
      </div>
    </section>

    <TasksCard />
    <MailCard />
    <ReportCard />
    <StationCard />
    <DataExportCard />

    <button type="button" class="button button--small logout" @click="signOut">
      {{ t('adminLogout') }}
    </button>
  </div>
</template>

<style scoped>
.device {
  display: flex;
  flex-direction: column;
  gap: var(--space-8);
  padding-top: var(--space-12);
  border-top: 1px solid var(--color-line);
}

.logout {
  align-self: flex-start;
  margin-top: auto;
}
</style>
