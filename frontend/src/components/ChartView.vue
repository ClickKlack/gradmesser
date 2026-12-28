<script setup lang="ts">
import type { EChartsType } from 'echarts/core';
import { onMounted, onUnmounted, ref, watch } from 'vue';
import { chartPng } from '../export/chart-image';
import { deliverFile } from '../export/file-delivery';
import { fileStem } from '../export/table-export';
import { t } from '../i18n';
import NavIcon from './NavIcon.vue';

const props = withDefaults(
  defineProps<{
    /** Optionen wie von den Bausteinen in charts/ erzeugt. */
    option: Record<string, unknown>;
    label: string;
    /** Knopf „Als Bild“ unter dem Diagramm (SPEC 8); Titel und Dateiname nennen das Diagramm. */
    downloadable?: boolean;
    /** Quellenangabe als Fußzeile im Bild, wenn das Diagramm Daten Dritter zeigt */
    source?: string | null;
  }>(),
  { downloadable: false, source: null },
);
// Klasse und Stil der Umgebung gelten dem Diagramm, nicht dem Knopf darunter.
defineOptions({ inheritAttrs: false });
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
const imageFailed = ref(false);

/** Breite auf A4 quer abzüglich der Ränder (SPEC 8, Druckansicht). */
const PRINT_WIDTH = 1000;

function resize(): void {
  chart?.resize();
}

// Beim Drucken passt sich das SVG nicht von selbst an die Seite an.
function resizeForPrint(): void {
  chart?.resize({ width: PRINT_WIDTH });
}

/**
 * ECharts merkt sich eine feste Breite; erst „auto“ gibt sie wieder an das Layout.
 * Chrome meldet das Ende des Drucks, solange noch das Drucklayout gilt. Darum wird
 * im nächsten Bild noch einmal gemessen, dann mit dem Layout am Schirm.
 */
function resizeAfterPrint(): void {
  chart?.resize({ width: 'auto' });
  requestAnimationFrame(resize);
}

async function saveImage(): Promise<void> {
  if (chart === null) {
    return;
  }
  imageFailed.value = false;
  try {
    const url = chart.getDataURL({ type: 'svg', backgroundColor: '#ffffff' });
    const size = { width: chart.getWidth(), height: chart.getHeight() };
    const blob = await chartPng(url, size, props.label, props.source);
    await deliverFile({ blob, fileName: `${fileStem(props.label)}.png` });
  } catch {
    imageFailed.value = true;
  }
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
  window.addEventListener('beforeprint', resizeForPrint);
  window.addEventListener('afterprint', resizeAfterPrint);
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
  window.removeEventListener('beforeprint', resizeForPrint);
  window.removeEventListener('afterprint', resizeAfterPrint);
  chart?.dispose();
  chart = null;
});
</script>

<template>
  <div ref="element" class="chart" role="img" :aria-label="label" v-bind="$attrs"></div>
  <div v-if="downloadable" class="chart-image">
    <button type="button" class="button button--small" data-test="chart-image" @click="saveImage">
      <NavIcon name="image" />
      {{ t('exportImage') }}
    </button>
    <p v-if="imageFailed" role="status" data-test="chart-image-failed">{{ t('exportFailed') }}</p>
  </div>
</template>

<style scoped>
.chart-image {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: var(--space-8);
}

.chart {
  width: 100%;
  /* Die Umgebung legt die Höhe fest, je nach Platz. */
  height: var(--chart-height, 18rem);
}
</style>
