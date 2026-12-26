<script setup lang="ts">
import { READING_FIELDS, type ReadingField } from '../api/history';
import { FIELD_KEYS } from '../fields';
import { t } from '../i18n';

const field = defineModel<ReadingField>({ required: true });
</script>

<template>
  <div class="field-choice" role="group" :aria-label="t('dayFieldChoice')">
    <button
      v-for="name in READING_FIELDS"
      :key="name"
      type="button"
      class="button button--small"
      :class="{ 'button--chosen': field === name }"
      :aria-pressed="field === name"
      :data-test="`field-${name}`"
      @click="field = name"
    >
      {{ t(FIELD_KEYS[name]) }}
    </button>
  </div>
</template>

<style scoped>
.field-choice {
  display: flex;
  gap: var(--space-8);
  flex-wrap: wrap;
}

.button--chosen {
  background: var(--color-primary);
  color: var(--color-surface);
}
</style>
