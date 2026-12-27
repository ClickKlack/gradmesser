<script setup lang="ts">
import ConnectionFailed from './ConnectionFailed.vue';
import { ref } from 'vue';
import { sendTestMail, type TestMailResult } from '../api/admin';
import { api } from '../api/client';
import { t } from '../i18n';

const result = ref<TestMailResult | null>(null);
const failed = ref(false);
const sending = ref(false);

async function send(): Promise<void> {
  sending.value = true;
  failed.value = false;
  result.value = null;
  try {
    result.value = await sendTestMail(api);
  } catch {
    failed.value = true;
  } finally {
    sending.value = false;
  }
}
</script>

<template>
  <section class="card stack" data-test="mail">
    <h2 class="section-title">{{ t('adminMailTitle') }}</h2>
    <p>{{ t('adminMailHint') }}</p>
    <button type="button" class="button button--secondary" :disabled="sending" @click="send">
      {{ sending ? t('adminMailSending') : t('adminMailTest') }}
    </button>
    <p v-if="result?.kind === 'sent'" role="status">{{ t('adminMailSent') }}</p>
    <p v-else-if="result?.kind === 'not_configured'" class="notice" role="alert">
      {{ t('adminMailNotConfigured') }}
    </p>
    <p v-else-if="result?.kind === 'failed'" class="notice" role="alert">
      {{ t('adminMailFailed', { detail: result.detail }) }}
    </p>
    <ConnectionFailed v-if="failed" />
  </section>
</template>
