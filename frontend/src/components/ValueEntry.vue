<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { t } from '../i18n';
import {
  displayText,
  parseTenths,
  pressKey,
  spokenValue,
  textFromTenths,
  type KeypadKey,
} from '../keypad-value';
import NumberKeypad from './NumberKeypad.vue';

/**
 * Ein Wert pro Bildschirm (SPEC 5.2). „Weiter“ geht erst mit gültigem Wert,
 * „Wert fehlt“ lässt eine Lücke.
 */
const props = defineProps<{
  title: string;
  hint?: string | undefined;
  field: 'current' | 'min' | 'max';
  initial: number | null | undefined;
  /** Angefangene Eingabe, die Vorrang vor dem gespeicherten Wert hat. */
  initialText?: string | undefined;
  allowMissing: boolean;
}>();
const emit = defineEmits<{ submit: [value: number | null]; input: [text: string] }>();

const text = ref(
  props.initialText ?? (typeof props.initial === 'number' ? textFromTenths(props.initial) : ''),
);
const tenths = computed(() => parseTenths(text.value));

function press(key: KeypadKey): void {
  text.value = pressKey(text.value, key);
  emit('input', text.value);
}

function submit(): void {
  if (tenths.value !== null) {
    emit('submit', tenths.value);
  }
}

const KEYS: Record<string, KeypadKey> = { ',': ',', '.': ',', '-': 'sign', Backspace: 'delete' };

/** Am PC geht die Eingabe auch über die echte Tastatur. */
function onKey(event: KeyboardEvent): void {
  if (event.key === 'Enter') {
    submit();
    return;
  }
  const key = /^\d$/.test(event.key) ? (event.key as KeypadKey) : KEYS[event.key];
  if (key !== undefined) {
    event.preventDefault();
    press(key);
  }
}

onMounted(() => document.addEventListener('keydown', onKey));
onUnmounted(() => document.removeEventListener('keydown', onKey));
</script>

<template>
  <section class="entry">
    <div>
      <h1 class="entry-title">{{ title }}</h1>
      <p v-if="hint">{{ hint }}</p>
    </div>
    <div class="value-field" :class="`value-field--${field}`">
      <output class="value-text" data-test="value">{{ displayText(text) || '–' }}</output>
      <p class="spoken" data-test="spoken">{{ tenths === null ? '' : spokenValue(tenths) }}</p>
    </div>
    <NumberKeypad @press="press" />
    <div class="actions">
      <button
        v-if="allowMissing"
        type="button"
        class="button button--secondary"
        @click="emit('submit', null)"
      >
        {{ t('captureMissing') }}
      </button>
      <button
        type="button"
        class="button button--primary"
        :disabled="tenths === null"
        @click="submit"
      >
        {{ t('captureNext') }}
      </button>
    </div>
  </section>
</template>

<style scoped>
.entry {
  display: flex;
  flex-direction: column;
  gap: var(--space-16);
}

.entry-title {
  margin: 0;
  font-size: 2rem;
  font-weight: 700;
  line-height: 1.2;
}

.value-field {
  border: 3px solid var(--color-primary);
  border-radius: var(--radius-large);
  background: var(--color-surface);
  padding: var(--space-12) var(--space-16);
  text-align: center;
}

.value-field--min {
  border-color: var(--color-min);
}

.value-field--max {
  border-color: var(--color-max);
}

.value-text {
  display: block;
  font-size: 4rem;
  font-weight: 700;
  line-height: 1;
  font-variant-numeric: tabular-nums;
}

.spoken {
  min-height: 1.35em;
}

.actions {
  display: flex;
  gap: var(--space-12);
}

.actions .button {
  flex: 1;
}
</style>
