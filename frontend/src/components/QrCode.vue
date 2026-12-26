<script setup lang="ts">
import { computed } from 'vue';
import { qrPath } from '../qr';

const props = defineProps<{ text: string; label: string }>();

// Ruhezone von vier Modulen, wie der Standard sie verlangt.
const QUIET = 4;
const qr = computed(() => qrPath(props.text));
const viewBox = computed(() => {
  const total = qr.value.size + QUIET * 2;
  return `${-QUIET} ${-QUIET} ${total} ${total}`;
});
</script>

<template>
  <svg class="qr" :viewBox="viewBox" role="img" :aria-label="label" shape-rendering="crispEdges">
    <rect :x="-QUIET" :y="-QUIET" width="100%" height="100%" fill="#ffffff" />
    <path :d="qr.path" fill="#000000" />
  </svg>
</template>

<style scoped>
.qr {
  display: block;
  width: 100%;
  max-width: 16rem;
  height: auto;
  margin: 0 auto;
}
</style>
