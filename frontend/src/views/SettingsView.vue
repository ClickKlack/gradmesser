<script setup lang="ts">
import PageHeader from '../components/PageHeader.vue';
import { t } from '../i18n';
</script>

<template>
  <div class="page">
    <PageHeader :title="t('settingsTitle')" back-to="/" />
    <nav class="stack">
      <RouterLink to="/about" class="button button--secondary">{{ t('aboutTitle') }}</RouterLink>
    </nav>
  </div>
</template>
