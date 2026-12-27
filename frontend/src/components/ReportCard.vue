<script setup lang="ts">
import type { TextKey } from '../locales/de';
import { failureKey } from '../updating';
import ConnectionFailed from './ConnectionFailed.vue';
import { computed, onMounted, ref, watch } from 'vue';
import {
  fetchReportStatus,
  sendReport,
  type ReportDelivery,
  type ReportStatus,
  type SendReportResult,
} from '../api/admin';
import { api } from '../api/client';
import { formatMonthName, formatTimestamp } from '../format';
import { t } from '../i18n';
import {
  previousMonth,
  reportMonthValue,
  reportMonths,
  reportPreviewUrl,
  reportYears,
} from '../report-month';
import ReportRecipientForm from './ReportRecipientForm.vue';

/**
 * Monatsversand in der Verwaltung (SPEC 9.2): Empfänger, Vorschau und
 * „Jetzt senden“ oder „Erneut senden“ für einen gewählten Monat.
 */
const now = new Date();
const start = previousMonth(now);
const year = ref(start.year);
const month = ref(start.month);
const years = reportYears(now);
const months = computed(() => reportMonths(year.value, now));
const chosen = computed(() => ({ year: year.value, month: month.value }));
const url = computed(() => reportPreviewUrl(chosen.value));

const status = ref<ReportStatus | null>(null);
const loadFailed = ref(false);
const sending = ref(false);
const result = ref<SendReportResult | null>(null);
const sendFailed = ref<TextKey | null>(null);

const delivery = computed<ReportDelivery | null>(
  () =>
    status.value?.deliveries.find((d) => d.year === year.value && d.month === month.value) ?? null,
);
/** Nach den erlaubten Versuchen braucht es den Admin (SPEC 9.2). */
const givenUp = computed(() =>
  (status.value?.deliveries ?? []).filter(
    (d) => d.status === 'failed' && d.attempts >= (status.value?.max_attempts ?? Infinity),
  ),
);

// Im laufenden Jahr gibt es keine künftigen Monate; dann den letzten möglichen nehmen.
watch(months, (available) => {
  month.value = Math.min(month.value, available.length);
});
watch(chosen, () => {
  result.value = null;
});

async function load(): Promise<void> {
  try {
    status.value = await fetchReportStatus(api);
    loadFailed.value = false;
  } catch {
    loadFailed.value = true;
  }
}

onMounted(load);

async function send(): Promise<void> {
  sending.value = true;
  sendFailed.value = null;
  result.value = null;
  try {
    const outcome = await sendReport(api, reportMonthValue(chosen.value));
    result.value = outcome;
    if (outcome.kind === 'sent' || outcome.kind === 'failed') {
      status.value = outcome.status;
    }
  } catch (error) {
    sendFailed.value = failureKey(error);
  } finally {
    sending.value = false;
  }
}

function monthLabel(d: { year: number; month: number }): string {
  return `${formatMonthName(d.month)} ${String(d.year)}`;
}
</script>

<template>
  <section class="card stack" data-test="report">
    <h2 class="section-title">{{ t('adminReportTitle') }}</h2>
    <p>{{ t('adminReportHint') }}</p>
    <p
      v-for="failed in givenUp"
      :key="`${failed.year}-${failed.month}`"
      class="notice"
      role="alert"
      data-test="report-given-up"
    >
      {{
        t('adminReportGivenUp', {
          month: monthLabel(failed),
          attempts: String(failed.attempts),
          detail: failed.last_error ?? '',
        })
      }}
    </p>
    <ReportRecipientForm @saved="load" />
    <div class="report-choice">
      <label class="field">
        <span class="field-label">{{ t('adminReportMonth') }}</span>
        <select v-model.number="month" class="select" data-test="report-month">
          <option v-for="value in months" :key="value" :value="value">
            {{ formatMonthName(value) }}
          </option>
        </select>
      </label>
      <label class="field">
        <span class="field-label">{{ t('adminReportYear') }}</span>
        <select v-model.number="year" class="select" data-test="report-year">
          <option v-for="value in years" :key="value" :value="value">{{ value }}</option>
        </select>
      </label>
    </div>
    <p v-if="delivery?.status === 'sent' && delivery.sent_at" data-test="report-delivery">
      {{ t('adminReportSentAt', { time: formatTimestamp(delivery.sent_at) }) }}
    </p>
    <p
      v-else-if="delivery?.status === 'failed'"
      class="notice"
      role="alert"
      data-test="report-delivery"
    >
      {{
        t('adminReportFailedAt', {
          time: formatTimestamp(delivery.updated_at),
          attempts: String(delivery.attempts),
          max: String(status?.max_attempts ?? ''),
          detail: delivery.last_error ?? '',
        })
      }}
    </p>
    <p v-else-if="status" data-test="report-delivery">{{ t('adminReportNotSent') }}</p>
    <!-- Ein normaler Link: Der Browser lädt die Datei mit der Anmeldung des Geräts herunter. -->
    <a class="button button--secondary" :href="url" download data-test="report-preview">
      {{ t('adminReportPreview') }}
    </a>
    <button
      type="button"
      class="button button--secondary"
      :disabled="sending || !status?.recipient"
      data-test="report-send"
      @click="send"
    >
      {{
        sending
          ? t('adminReportSending')
          : delivery?.status === 'sent'
            ? t('adminReportResend')
            : t('adminReportSendNow')
      }}
    </button>
    <p v-if="status && !status.recipient" data-test="report-no-recipient">
      {{ t('adminReportNoRecipient') }}
    </p>
    <p v-if="result?.kind === 'sent'" role="status">{{ t('adminReportSent') }}</p>
    <p v-else-if="result?.kind === 'not_configured'" class="notice" role="alert">
      {{ t('adminMailNotConfigured') }}
    </p>
    <p v-else-if="result?.kind === 'recipient_missing'" class="notice" role="alert">
      {{ t('adminReportNoRecipient') }}
    </p>
    <p v-else-if="result?.kind === 'failed'" class="notice" role="alert">
      {{ t('adminReportSendFailed', { detail: result.detail }) }}
    </p>
    <p v-if="sendFailed" class="notice" role="alert">{{ t(sendFailed) }}</p>
    <ConnectionFailed v-else-if="loadFailed" />
  </section>
</template>

<style scoped>
.report-choice {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--space-12);
}
</style>
