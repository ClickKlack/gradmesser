<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import { t } from '../i18n';
import { formatPairingCode } from '../pairing-code';

/**
 * Großer Code mit Restzeit und Kopierknopf. Gemeinsam für die Verwaltung und
 * „Weiteres Gerät hinzufügen“.
 */
const props = defineProps<{ code: string; expiresInSeconds: number }>();
const emit = defineEmits<{ expired: [] }>();

const remainingSeconds = ref(props.expiresInSeconds);
const copyResult = ref<'copied' | 'failed' | null>(null);
// Restzeit vom Server, gezählt ab Erhalt, damit eine falsch gehende Geräteuhr nicht stört.
const expiresAt = Date.now() + props.expiresInSeconds * 1000;
let timer: ReturnType<typeof setInterval> | null = null;

function update(): void {
  remainingSeconds.value = Math.max(0, Math.ceil((expiresAt - Date.now()) / 1000));
  if (remainingSeconds.value === 0) {
    stop();
    emit('expired');
  }
}

function stop(): void {
  if (timer !== null) {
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
  // Die Zwischenablage gibt es nur über HTTPS oder auf localhost.
  try {
    await navigator.clipboard.writeText(formatPairingCode(props.code));
    copyResult.value = 'copied';
  } catch {
    copyResult.value = 'failed';
  }
}

onMounted(() => {
  timer = setInterval(update, 1000);
});

onUnmounted(stop);
</script>

<template>
  <div class="code-panel">
    <div class="code-row">
      <p class="code" data-test="code">{{ formatPairingCode(code) }}</p>
      <button type="button" class="button button--small" @click="copyCode">
        {{ t('adminCopyCode') }}
      </button>
    </div>
    <p>{{ remainingText() }}</p>
    <p v-if="copyResult === 'copied'" role="status">{{ t('adminCodeCopied') }}</p>
    <p v-else-if="copyResult === 'failed'" class="notice" role="alert">
      {{ t('adminCopyFailed') }}
    </p>
  </div>
</template>

<style scoped>
.code-panel {
  display: flex;
  flex-direction: column;
  gap: var(--space-12);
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
</style>
