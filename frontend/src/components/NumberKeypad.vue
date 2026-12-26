<script setup lang="ts">
import { t } from '../i18n';
import type { KeypadKey } from '../keypad-value';

/**
 * Eigener Ziffernblock statt Handytastatur (SPEC 5.2): drei Spalten, breite
 * beschriftete Vorzeichentaste. Die Tasten nehmen keinen Fokus an, damit am
 * Handy nie die Systemtastatur aufgeht.
 */
const emit = defineEmits<{ press: [key: KeypadKey] }>();

const digits: KeypadKey[] = ['7', '8', '9', '4', '5', '6', '1', '2', '3'];
</script>

<template>
  <div class="keypad">
    <button
      v-for="digit in digits"
      :key="digit"
      type="button"
      class="key"
      @mousedown.prevent
      @click="emit('press', digit)"
    >
      {{ digit }}
    </button>
    <button
      type="button"
      class="key"
      :aria-label="t('keypadComma')"
      @mousedown.prevent
      @click="emit('press', ',')"
    >
      ,
    </button>
    <button type="button" class="key" @mousedown.prevent @click="emit('press', '0')">0</button>
    <button
      type="button"
      class="key key--small-text"
      @mousedown.prevent
      @click="emit('press', 'delete')"
    >
      {{ t('keypadDelete') }}
    </button>
    <button type="button" class="key key--sign" @mousedown.prevent @click="emit('press', 'sign')">
      {{ t('keypadSign') }}
    </button>
  </div>
</template>

<style scoped>
.keypad {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: var(--space-8);
}

.key {
  min-height: 4.375rem;
  border: 0;
  border-radius: var(--radius-small);
  background: var(--color-surface);
  box-shadow: 0 2px 0 var(--color-key-edge);
  color: var(--color-text);
  font: inherit;
  font-size: 2.125rem;
  font-weight: 700;
  line-height: 1;
  cursor: pointer;
}

.key:active {
  background: var(--color-secondary);
}

.key--small-text {
  font-size: 1.375rem;
}

.key--sign {
  grid-column: 1 / -1;
  background: var(--color-secondary);
  font-size: 1.625rem;
}

.key--sign:active {
  background: var(--color-disabled);
}
</style>
