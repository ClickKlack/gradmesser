<script setup lang="ts">
import { t } from '../i18n';
import { updating } from '../updating';
</script>

<template>
  <!-- Während eines Deployments erklärt der Hinweis der App den Ausfall; eine zweite Meldung verwirrt nur. -->
  <p v-if="!updating" class="notice" role="alert">{{ t('connectionFailed') }}</p>
</template>
