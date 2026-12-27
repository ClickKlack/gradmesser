<script setup lang="ts">
import PageHeader from '../components/PageHeader.vue';
import ReminderCard from '../components/ReminderCard.vue';
import ReportRecipientCard from '../components/ReportRecipientCard.vue';
import TargetTimeCard from '../components/TargetTimeCard.vue';
import { t } from '../i18n';
import { currentSession } from '../session';
</script>

<template>
  <div class="page">
    <PageHeader :title="t('settingsTitle')" back-to="/" />
    <TargetTimeCard />
    <ReminderCard />
    <ReportRecipientCard />
    <nav class="stack">
      <RouterLink
        v-if="currentSession?.user.role === 'recorder'"
        to="/devices/add"
        class="button button--secondary"
        >{{ t('addDeviceTitle') }}</RouterLink
      >
      <RouterLink to="/devices" class="button button--secondary">{{
        t('devicesTitle')
      }}</RouterLink>
      <RouterLink
        v-if="currentSession?.user.role === 'admin'"
        to="/admin"
        class="button button--secondary"
        >{{ t('adminTitle') }}</RouterLink
      >
      <RouterLink to="/about" class="button button--secondary">{{ t('aboutTitle') }}</RouterLink>
    </nav>
  </div>
</template>
