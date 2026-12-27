<script setup lang="ts">
import { t } from '../i18n';
import ReportRecipientForm from './ReportRecipientForm.vue';

/** Monatsliste per Mail in den Einstellungen des Ablesers (SPEC 9.2). */
</script>

<template>
  <section class="card stack" data-test="report-recipient-card">
    <h2 class="section-title">{{ t('reportRecipientTitle') }}</h2>
    <p>{{ t('reportRecipientHint') }}</p>
    <ReportRecipientForm />
  </section>
</template>
