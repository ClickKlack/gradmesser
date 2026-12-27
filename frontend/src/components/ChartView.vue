<script setup lang="ts">
import type { EChartsType } from 'echarts/core';
import { onMounted, onUnmounted, ref, watch } from 'vue';

/** Optionen wie von den Bausteinen in charts/ erzeugt. */
const props = defineProps<{ option: Record<string, unknown>; label: string }>();
const emit = defineEmits<{
  /** Wert der x-Achse am angetippten Punkt: Jahr oder Index des Stichtags. */
  point: [value: number];
  /** Wert der gezeigten oder angetippten Zelle, etwa [Stichtag, Zeile, °C] in der Heatmap. */
  item: [value: number[]];
}>();
const element = ref<HTMLDivElement | null>(null);

interface ItemEvent {
  value?: unknown;
}

interface AxisPointerEvent {
  axesInfo?: { axisDim: string; value: number }[];
}

let chart: EChartsType | null = null;
let disposed = false;
let observer: ResizeObserver | null = null;

function resize(): void {
  chart?.resize();
}

function pointed(event: AxisPointerEvent): void {
  const axis = event.axesInfo?.find((info) => info.axisDim === 'x');
  if (axis !== undefined) {
    emit('point', axis.value);
  }
}

function itemPointed(event: ItemEvent): void {
  if (Array.isArray(event.value) && event.value.every((part) => typeof part === 'number')) {
    emit('item', event.value as number[]);
  }
}

onMounted(async () => {
  const { init } = await import('../charts/echarts');
  if (disposed || element.value === null) {
    return;
  }
  const instance = init(element.value, undefined, { renderer: 'svg' });
  instance.setOption(props.option, true);
  instance.on('updateAxisPointer', (event) => pointed(event as AxisPointerEvent));
  // Zeigen am Desktop und Antippen am Touchscreen nennen dieselbe Zelle.
  instance.on('mouseover', (event) => itemPointed(event as ItemEvent));
  instance.on('click', (event) => itemPointed(event as ItemEvent));
  chart = instance;
  // Die Breite hängt am Layout drumherum, nicht nur am Fenster.
  if (typeof ResizeObserver === 'function') {
    observer = new ResizeObserver(resize);
    observer.observe(element.value);
  } else {
    window.addEventListener('resize', resize);
  }
});

watch(
  () => props.option,
  (option) => chart?.setOption(option, true),
);

onUnmounted(() => {
  disposed = true;
  observer?.disconnect();
  window.removeEventListener('resize', resize);
  chart?.dispose();
  chart = null;
});
</script>

<template>
  <div ref="element" class="chart" role="img" :aria-label="label"></div>
</template>

<style scoped>
.chart {
  width: 100%;
  /* Die Umgebung legt die Höhe fest, je nach Platz. */
  height: var(--chart-height, 18rem);
}
</style>
