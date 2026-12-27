<script setup lang="ts">
import { failureKey } from '../updating';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { api, ApiError } from '../api/client';
import { redeemPairingCode } from '../api/session';
import { detectDeviceLabel } from '../device-label';
import { t } from '../i18n';
import type { TextKey } from '../locales/de';
import {
  normalizePairingCode,
  PAIRING_CODE_LENGTH,
  pairingCodeFromClipboard,
  pairingCodeFromHash,
  pairingCodeSlots,
} from '../pairing-code';
import { offerReminder } from '../reminder-offer';
import { setSession } from '../session';

const router = useRouter();
const code = ref('');
const busy = ref(false);
const done = ref(false);
const error = ref<TextKey | null>(null);

const focused = ref(false);
const codeInput = ref<HTMLInputElement | null>(null);
const slots = computed(() => pairingCodeSlots(code.value));
const complete = computed(() => code.value.length === PAIRING_CODE_LENGTH);

const ERROR_TEXTS: Record<string, TextKey> = {
  pairing_code_invalid: 'pairCodeInvalid',
  device_limit_reached: 'pairDeviceLimit',
  too_many_attempts: 'tooManyAttempts',
};

onMounted(() => {
  // Strg+V wirkt überall auf der Seite, nicht nur im Eingabefeld.
  document.addEventListener('paste', onPaste);
  // Code aus dem QR-Code vorbelegen, aber erst nach Antippen einlösen (SPEC 11).
  const fromHash = pairingCodeFromHash(window.location.hash);
  if (fromHash !== '') {
    code.value = fromHash;
    window.history.replaceState(window.history.state, '', window.location.pathname);
  }
  // Manche Browser lösen Einfügen nur in einem Eingabefeld aus. Mit dem Fokus
  // im Feld wirken Tippen und Strg+V sofort.
  focusInput();
});

function focusInput(): void {
  codeInput.value?.focus();
}

// Ein Klick neben das Feld holt den Fokus zurück; Knöpfe und Links behalten ihre Wirkung.
function onPageClick(event: MouseEvent): void {
  const target = event.target as HTMLElement | null;
  if (done.value || target?.closest('a, button') != null) {
    return;
  }
  focusInput();
}

function onInput(event: Event): void {
  code.value = normalizePairingCode((event.target as HTMLInputElement).value);
  error.value = null;
}

onUnmounted(() => {
  document.removeEventListener('paste', onPaste);
});

// Ein eingefügter Code ersetzt die bisherige Eingabe, statt an der Cursorstelle zu landen.
function onPaste(event: ClipboardEvent): void {
  if (done.value) {
    return;
  }
  const pasted = pairingCodeFromClipboard(event.clipboardData?.getData('text') ?? '');
  if (pasted === null) {
    return;
  }
  event.preventDefault();
  code.value = pasted;
  error.value = null;
}

async function submit(): Promise<void> {
  if (!complete.value || busy.value) {
    return;
  }
  busy.value = true;
  error.value = null;
  try {
    setSession(await redeemPairingCode(api, code.value, detectDeviceLabel(navigator.userAgent)));
    // Die Startseite bietet danach einmal die Erinnerung an (SPEC 5.7).
    offerReminder();
    done.value = true;
  } catch (caught) {
    const apiCode = caught instanceof ApiError ? caught.code : null;
    error.value = (apiCode !== null ? ERROR_TEXTS[apiCode] : undefined) ?? failureKey(caught);
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div class="page" @click="onPageClick">
    <header>
      <p class="app-name">{{ t('appName') }}</p>
      <h1 class="page-title">{{ t('pairTitle') }}</h1>
    </header>

    <template v-if="done">
      <p class="card done" role="status">{{ t('pairDone') }}</p>
      <button type="button" class="button button--primary" @click="router.push({ name: 'home' })">
        {{ t('pairContinue') }}
      </button>
    </template>

    <form v-else class="stack" @submit.prevent="submit">
      <p>{{ t('pairIntro') }}</p>
      <label class="field code-field">
        <span class="field-label">{{ t('pairCodeLabel') }}</span>
        <span class="code-boxes" aria-hidden="true">
          <template v-for="(digit, index) in slots" :key="index">
            <span v-if="index === 4" class="code-dash">-</span>
            <span
              class="code-box"
              :class="{ 'code-box--next': focused && index === Math.min(code.length, 7) }"
              data-test="code-box"
              >{{ digit }}</span
            >
          </template>
          <!-- Das echte Feld liegt unsichtbar darüber: Tastatur, Einfügen und Autofill bleiben erhalten. -->
          <input
            ref="codeInput"
            class="code-input"
            :value="code"
            inputmode="numeric"
            autocomplete="one-time-code"
            @input="onInput"
            @focus="focused = true"
            @blur="focused = false"
          />
        </span>
      </label>
      <p v-if="error" class="notice" role="alert">{{ t(error) }}</p>
      <button type="submit" class="button button--primary" :disabled="!complete || busy">
        {{ t('pairSubmit') }}
      </button>
      <RouterLink to="/login" class="text-link admin-link">{{ t('pairAdminLink') }}</RouterLink>
    </form>
  </div>
</template>

<style scoped>
.app-name {
  font-weight: 700;
  color: var(--color-primary);
}

.code-field {
  align-items: center;
  text-align: center;
}

.code-boxes {
  position: relative;
  display: flex;
  justify-content: center;
  align-items: center;
  gap: var(--space-8);
  width: 100%;
}

.code-box {
  display: flex;
  flex: 1 1 0;
  max-width: 3.5rem;
  min-height: 4rem;
  align-items: center;
  justify-content: center;
  border: 3px solid var(--color-primary);
  border-radius: var(--radius-small);
  background: var(--color-surface);
  font-size: 2rem;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.code-box--next {
  outline: 4px solid var(--color-text);
  outline-offset: 2px;
}

.code-dash {
  font-size: 2rem;
  font-weight: 700;
}

.code-input {
  position: absolute;
  inset: 0;
  width: 100%;
  border: 0;
  background: transparent;
  color: transparent;
  caret-color: transparent;
  font-size: 2rem;
  opacity: 0.01;
}

.done {
  font-size: 1.5rem;
  font-weight: 700;
}

.admin-link {
  align-self: center;
  margin-top: var(--space-16);
}
</style>
