<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue';
import { yearsChartOption, type YearsChartInput } from '../charts/years-chart';

const props = defineProps<{ input: YearsChartInput; label: string }>();
const element = ref<HTMLDivElement | null>(null);

interface ChartHandle {
  setOption(option: object, notMerge?: boolean): void;
  resize(): void;
  dispose(): void;
}

let chart: ChartHandle | null = null;
let disposed = false;
let observer: ResizeObserver | null = null;

function resize(): void {
  chart?.resize();
}

onMounted(async () => {
  const { init } = await import('../charts/echarts');
  if (disposed || element.value === null) {
    return;
  }
  chart = init(element.value, undefined, { renderer: 'svg' });
  chart.setOption(yearsChartOption(props.input), true);
  // Die Breite hängt am Layout drumherum, nicht nur am Fenster.
  if (typeof ResizeObserver === 'function') {
    observer = new ResizeObserver(resize);
    observer.observe(element.value);
  } else {
    window.addEventListener('resize', resize);
  }
});

watch(
  () => props.input,
  (input) => chart?.setOption(yearsChartOption(input), true),
  { deep: true },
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
  <div ref="element" class="years-chart" role="img" :aria-label="label"></div>
</template>

<style scoped>
.years-chart {
  width: 100%;
  height: 16rem;
}
</style>
