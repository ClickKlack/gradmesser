<script setup lang="ts">
import { failureKey, hiddenWhileUpdating } from '../updating';
import { onMounted, ref } from 'vue';
import { api, ApiError } from '../api/client';
import { fetchDevices, removeDevice, renameDevice, type DeviceInfo } from '../api/devices';
import PageHeader from '../components/PageHeader.vue';
import { formatTimestampDate } from '../format';
import { t } from '../i18n';
import type { TextKey } from '../locales/de';

type Mode = { kind: 'idle' } | { kind: 'rename'; id: number } | { kind: 'remove'; id: number };

const devices = ref<DeviceInfo[] | null>(null);
const mode = ref<Mode>({ kind: 'idle' });
const newLabel = ref('');
const error = ref<TextKey | null>(null);

async function load(): Promise<void> {
  try {
    devices.value = await fetchDevices(api);
  } catch {
    error.value = 'connectionFailed';
  }
}

function startRename(device: DeviceInfo): void {
  error.value = null;
  newLabel.value = device.label;
  mode.value = { kind: 'rename', id: device.id };
}

function startRemove(device: DeviceInfo): void {
  error.value = null;
  mode.value = { kind: 'remove', id: device.id };
}

function reset(): void {
  mode.value = { kind: 'idle' };
}

async function saveRename(id: number): Promise<void> {
  try {
    const updated = await renameDevice(api, id, newLabel.value);
    devices.value = (devices.value ?? []).map((device) => (device.id === id ? updated : device));
    reset();
  } catch (caught) {
    error.value =
      caught instanceof ApiError && caught.code === 'label_invalid'
        ? 'devicesLabelInvalid'
        : failureKey(caught);
  }
}

async function confirmRemove(id: number): Promise<void> {
  try {
    await removeDevice(api, id);
    devices.value = (devices.value ?? []).filter((device) => device.id !== id);
    reset();
  } catch (caught) {
    error.value = failureKey(caught);
  }
}

function lastUsed(device: DeviceInfo): string {
  return device.last_used_at === null
    ? t('devicesNeverUsed')
    : t('devicesLastUsed', { date: formatTimestampDate(device.last_used_at) });
}

onMounted(load);
</script>

<template>
  <div class="page">
    <PageHeader :title="t('devicesTitle')" back-to="/settings" />

    <p v-if="error && !hiddenWhileUpdating(error)" class="notice" role="alert">{{ t(error) }}</p>

    <section v-for="device in devices ?? []" :key="device.id" class="card stack" data-test="device">
      <h2 class="section-title">
        {{ device.label }}
        <span v-if="device.current" class="current">{{ t('devicesCurrent') }}</span>
      </h2>
      <p>{{ t('devicesPairedOn', { date: formatTimestampDate(device.created_at) }) }}</p>
      <p>{{ lastUsed(device) }}</p>

      <form
        v-if="mode.kind === 'rename' && mode.id === device.id"
        class="stack"
        @submit.prevent="saveRename(device.id)"
      >
        <label class="field">
          <span class="field-label">{{ t('devicesNameLabel') }}</span>
          <input v-model="newLabel" class="text-input" maxlength="40" />
        </label>
        <button type="submit" class="button button--secondary">{{ t('devicesSave') }}</button>
        <button type="button" class="button button--small" @click="reset">
          {{ t('devicesCancel') }}
        </button>
      </form>

      <div v-else-if="mode.kind === 'remove' && mode.id === device.id" class="stack">
        <p class="notice" role="alert">
          {{ t('devicesRemoveQuestion', { label: device.label }) }}
        </p>
        <button type="button" class="button button--secondary" @click="confirmRemove(device.id)">
          {{ t('devicesRemoveConfirm') }}
        </button>
        <button type="button" class="button button--small" @click="reset">
          {{ t('devicesCancel') }}
        </button>
      </div>

      <div v-else class="actions">
        <button type="button" class="button button--small" @click="startRename(device)">
          {{ t('devicesRename') }}
        </button>
        <button
          v-if="!device.current"
          type="button"
          class="button button--small"
          @click="startRemove(device)"
        >
          {{ t('devicesRemove') }}
        </button>
      </div>
    </section>

    <p v-if="devices">{{ t('devicesLimitHint') }}</p>
  </div>
</template>

<style scoped>
.current {
  display: inline-block;
  margin-left: var(--space-8);
  padding: 0 var(--space-8);
  border-radius: var(--radius-small);
  background: var(--color-secondary);
  font-size: 1.25rem;
  vertical-align: middle;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-12);
}
</style>
