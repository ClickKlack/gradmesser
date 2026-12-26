<script setup lang="ts" generic="T extends string">
/** Große Umschaltknöpfe, von denen genau einer gewählt ist (SPEC 7.6). */
defineProps<{ label: string; options: { value: T; label: string }[]; name: string }>();
const model = defineModel<T>({ required: true });
</script>

<template>
  <div class="choice-group" role="group" :aria-label="label">
    <span class="choice-label" aria-hidden="true">{{ label }}</span>
    <div class="choice-buttons">
      <button
        v-for="option in options"
        :key="option.value"
        type="button"
        class="button button--small"
        :class="{ 'button--chosen': model === option.value }"
        :aria-pressed="model === option.value"
        :data-test="`${name}-${option.value}`"
        @click="model = option.value"
      >
        {{ option.label }}
      </button>
    </div>
  </div>
</template>

<style scoped>
.choice-group {
  display: flex;
  flex-direction: column;
  gap: var(--space-8);
}

.choice-label {
  font-weight: 700;
}

.choice-buttons {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-8);
}

.button--chosen {
  background: var(--color-primary);
  color: var(--color-surface);
}
</style>
