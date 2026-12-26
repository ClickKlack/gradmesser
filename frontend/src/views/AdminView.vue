<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { cancelPairingCode, createPairingCode, fetchRecorders, type Recorder } from '../api/admin';
import { api } from '../api/client';
import { logout } from '../api/session';
import PageHeader from '../components/PageHeader.vue';
import { t } from '../i18n';
import { formatPairingCode } from '../pairing-code';
import { setSession } from '../session';

interface ActiveCode {
  recorder: Recorder;
  code: string;
  expiresAt: number;
}

const router = useRouter();
const recorders = ref<Recorder[] | null>(null);
const active = ref<ActiveCode | null>(null);
const remainingSeconds = ref(0);
const failed = ref(false);
const copyResult = ref<'copied' | 'failed' | null>(null);
let timer: ReturnType<typeof setInterval> | null = null;

function updateRemaining(): void {
  if (active.value === null) {
    return;
  }
  remainingSeconds.value = Math.max(0, Math.ceil((active.value.expiresAt - Date.now()) / 1000));
  if (remainingSeconds.value === 0 && timer !== null) {
    clearInterval(timer);
    timer = null;
  }
}

function remainingText(): string {
  const minutes = Math.floor(remainingSeconds.value / 60);
  const seconds = String(remainingSeconds.value % 60).padStart(2, '0');
  return t('adminCodeRemaining', { minutes: String(minutes), seconds });
}

async function copyCode(): Promise<void> {
  if (active.value === null) {
    return;
  }
  // Die Zwischenablage gibt es nur über HTTPS oder auf localhost.
  try {
    await navigator.clipboard.writeText(formatPairingCode(active.value.code));
    copyResult.value = 'copied';
  } catch {
    copyResult.value = 'failed';
  }
}

async function create(recorder: Recorder): Promise<void> {
  failed.value = false;
  copyResult.value = null;
  try {
    const issued = await createPairingCode(api, recorder.id);
    // Restzeit vom Server, damit eine falsch gehende Geräteuhr nicht stört.
    active.value = {
      recorder,
      code: issued.code,
      expiresAt: Date.now() + issued.expires_in_seconds * 1000,
    };
    updateRemaining();
    if (timer === null) {
      timer = setInterval(updateRemaining, 1000);
    }
  } catch {
    failed.value = true;
  }
}

async function cancel(): Promise<void> {
  if (active.value === null) {
    return;
  }
  const { recorder } = active.value;
  active.value = null;
  try {
    await cancelPairingCode(api, recorder.id);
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

onMounted(async () => {
  try {
    recorders.value = await fetchRecorders(api);
  } catch {
    failed.value = true;
  }
});

onUnmounted(() => {
  if (timer !== null) {
    clearInterval(timer);
  }
});
</script>

<template>
  <div class="page">
    <PageHeader :title="t('adminTitle')" back-to="/settings" />

    <p v-if="failed" class="notice" role="alert">{{ t('connectionFailed') }}</p>

    <section v-if="active" class="card code-card">
      <h2 class="section-title">{{ t('adminCodeFor', { name: active.recorder.display_name }) }}</h2>
      <template v-if="remainingSeconds > 0">
        <div class="code-row">
          <p class="code" data-test="code">{{ formatPairingCode(active.code) }}</p>
          <button type="button" class="button button--small" @click="copyCode">
            {{ t('adminCopyCode') }}
          </button>
        </div>
        <p v-if="copyResult === 'copied'" role="status">{{ t('adminCodeCopied') }}</p>
        <p v-else-if="copyResult === 'failed'" class="notice" role="alert">
          {{ t('adminCopyFailed') }}
        </p>
        <p>{{ remainingText() }}</p>
        <p>{{ t('adminCodeHint') }}</p>
        <button type="button" class="button button--secondary" @click="cancel">
          {{ t('adminCancelCode') }}
        </button>
      </template>
      <template v-else>
        <p class="notice" role="alert">{{ t('adminCodeExpired') }}</p>
        <button type="button" class="button button--secondary" @click="create(active.recorder)">
          {{ t('adminNewCode') }}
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

    <button type="button" class="button button--small logout" @click="signOut">
      {{ t('adminLogout') }}
    </button>
  </div>
</template>

<style scoped>
.code-card {
  display: flex;
  flex-direction: column;
  gap: var(--space-16);
}

.code-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--space-16);
}

.code {
  font-size: 3rem;
  font-weight: 700;
  letter-spacing: 0.1em;
  font-variant-numeric: tabular-nums;
  color: var(--color-primary);
}

.logout {
  align-self: flex-start;
  margin-top: auto;
}
</style>
