<script setup lang="ts">
import { failureKey } from '../updating';
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { api, ApiError } from '../api/client';
import { loginAdmin } from '../api/session';
import PageHeader from '../components/PageHeader.vue';
import { detectDeviceLabel } from '../device-label';
import { t } from '../i18n';
import type { TextKey } from '../locales/de';
import { setSession } from '../session';

const router = useRouter();
const password = ref('');
const busy = ref(false);
const error = ref<TextKey | null>(null);

const ERROR_TEXTS: Record<string, TextKey> = {
  password_invalid: 'loginPasswordInvalid',
  too_many_attempts: 'tooManyAttempts',
};

async function submit(): Promise<void> {
  if (password.value === '' || busy.value) {
    return;
  }
  busy.value = true;
  error.value = null;
  try {
    setSession(await loginAdmin(api, password.value, detectDeviceLabel(navigator.userAgent)));
    password.value = '';
    await router.push({ name: 'admin' });
  } catch (caught) {
    const apiCode = caught instanceof ApiError ? caught.code : null;
    error.value = (apiCode !== null ? ERROR_TEXTS[apiCode] : undefined) ?? failureKey(caught);
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div class="page">
    <PageHeader :title="t('loginTitle')" back-to="/pair" />
    <form class="stack" @submit.prevent="submit">
      <label class="field">
        <span class="field-label">{{ t('loginPasswordLabel') }}</span>
        <input
          v-model="password"
          class="text-input"
          type="password"
          autocomplete="current-password"
        />
      </label>
      <p v-if="error" class="notice" role="alert">{{ t(error) }}</p>
      <button type="submit" class="button button--primary" :disabled="password === '' || busy">
        {{ t('loginSubmit') }}
      </button>
    </form>
  </div>
</template>
