<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue';
import type { TableCell } from '../api/tables';
import type { CellPosition, GridRow } from '../table-grid';
import { formatMeanDegrees } from '../format';
import { t } from '../i18n';

const props = defineProps<{
  years: number[];
  runningYear: number | null;
  rows: GridRow[];
  colors: boolean;
  large: boolean;
  /** Klartext zur markierten Zelle für die feste Zeile über der Tabelle. */
  describe: (position: CellPosition) => string;
  initialActive: CellPosition | null;
  firstHeader: string;
}>();

const emit = defineEmits<{
  open: [position: CellPosition];
  openYear: [year: number];
  active: [position: CellPosition];
}>();

const scroller = ref<HTMLDivElement | null>(null);
const active = ref<CellPosition | null>(props.initialActive);
const columnCount = computed(() => props.years.length + 2);
const line = computed(() =>
  active.value === null ? t('tablesHint') : props.describe(active.value),
);

function isActive(row: number, col: number): boolean {
  return active.value?.row === row && active.value.col === col;
}

/** Nur eine Zelle ist per Tab erreichbar, die übrigen über die Pfeiltasten. */
function tabIndex(row: number, col: number): number {
  return (active.value === null ? row === 0 && col === 0 : isActive(row, col)) ? 0 : -1;
}

function mark(position: CellPosition): void {
  active.value = position;
  emit('active', position);
}

async function moveTo(position: CellPosition): Promise<void> {
  mark(position);
  await nextTick();
  const cell = scroller.value?.querySelector<HTMLElement>(
    `[data-cell="${position.row}-${position.col}"]`,
  );
  cell?.focus();
}

function open(position: CellPosition): void {
  // „Gesamt“ und „Üblich“ haben keine Einzelwerte.
  if (position.col < props.years.length) {
    emit('open', position);
  }
}

const MOVES: Record<string, [number, number]> = {
  ArrowUp: [-1, 0],
  ArrowDown: [1, 0],
  ArrowLeft: [0, -1],
  ArrowRight: [0, 1],
};

function onKey(event: KeyboardEvent, position: CellPosition): void {
  if (event.key === 'Enter') {
    event.preventDefault();
    open(position);
    return;
  }
  const move = MOVES[event.key];
  if (move === undefined) {
    return;
  }
  event.preventDefault();
  void moveTo({
    row: Math.min(Math.max(position.row + move[0], 0), props.rows.length - 1),
    col: Math.min(Math.max(position.col + move[1], 0), columnCount.value - 1),
  });
}

/** Zart blau oder braun je nach Abstand zu „Üblich“, voll ab 3 °C (SPEC 7.6). */
function tint(cell: TableCell): Record<string, string> {
  if (!props.colors || cell.anomaly === null || !cell.reliable) {
    return {};
  }
  const strength = Math.min(Math.abs(cell.anomaly) / 30, 1) * 0.3;
  const rgb = cell.anomaly < 0 ? '24, 79, 148' : '138, 54, 0';
  return { backgroundColor: `rgba(${rgb}, ${strength.toFixed(3)})` };
}

onMounted(() => {
  const element = scroller.value;
  if (element === null) {
    return;
  }
  // Waagerecht startet die Tabelle beim neuesten Jahr (SPEC 7.6).
  element.scrollLeft = element.scrollWidth;
  if (props.initialActive !== null) {
    const cell = element.querySelector<HTMLElement>(
      `[data-cell="${props.initialActive.row}-${props.initialActive.col}"]`,
    );
    cell?.focus({ preventScroll: false });
  }
});
</script>

<template>
  <div class="number-table" :class="{ 'number-table--large': large }">
    <p class="table-line" aria-live="polite" data-test="table-line">{{ line }}</p>
    <div ref="scroller" class="table-scroller">
      <table class="grid" role="grid">
        <thead>
          <tr>
            <th scope="col" class="corner">{{ firstHeader }}</th>
            <th
              v-for="(year, col) in years"
              :key="year"
              scope="col"
              :class="{ 'is-marked': active?.col === col }"
            >
              <button type="button" class="year-button" @click="emit('openYear', year)">
                {{ year }}<span v-if="year === runningYear" aria-hidden="true">*</span>
              </button>
            </th>
            <th scope="col" :class="{ 'is-marked': active?.col === years.length }">
              {{ t('tablesTotal') }}
            </th>
            <th scope="col" :class="{ 'is-marked': active?.col === years.length + 1 }">
              {{ t('tablesUsual') }}
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="(row, rowIndex) in rows"
            :key="row.key"
            :class="{ 'has-separator': row.separator }"
          >
            <th scope="row" :class="{ 'is-marked': active?.row === rowIndex }">{{ row.label }}</th>
            <td
              v-for="(cell, col) in row.cells"
              :key="cell.year"
              :data-cell="`${rowIndex}-${col}`"
              :tabindex="tabIndex(rowIndex, col)"
              :class="{
                unreliable: !cell.reliable,
                warmest: cell.warmest,
                coldest: cell.coldest,
                'is-active': isActive(rowIndex, col),
                'is-cross': active !== null && (active.row === rowIndex || active.col === col),
              }"
              :style="tint(cell)"
              @mouseenter="mark({ row: rowIndex, col })"
              @focus="mark({ row: rowIndex, col })"
              @click="open({ row: rowIndex, col })"
              @keydown="onKey($event, { row: rowIndex, col })"
            >
              {{ cell.value === null ? '' : formatMeanDegrees(cell.value) }}
            </td>
            <td
              v-for="(summary, offset) in [row.total, row.usual]"
              :key="offset"
              class="summary"
              :data-cell="`${rowIndex}-${years.length + offset}`"
              :tabindex="tabIndex(rowIndex, years.length + offset)"
              :class="{ 'is-active': isActive(rowIndex, years.length + offset) }"
              @mouseenter="mark({ row: rowIndex, col: years.length + offset })"
              @focus="mark({ row: rowIndex, col: years.length + offset })"
              @keydown="onKey($event, { row: rowIndex, col: years.length + offset })"
            >
              {{ summary.value === null ? '' : formatMeanDegrees(summary.value) }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<style scoped>
.number-table {
  /* Einzige Ausnahme von der Mindestgröße: 18 px bei allen Jahren (SPEC 7.6). */
  font-size: 1.125rem;
}

.number-table--large {
  font-size: 1.5rem;
}

.table-line {
  min-height: 1.75rem;
  margin-bottom: var(--space-8);
  font-size: 1.25rem;
}

.table-scroller {
  overflow: auto;
  max-height: calc(100vh - 16rem);
  background: var(--color-surface);
  border-radius: var(--radius-small);
}

.grid {
  border-collapse: separate;
  border-spacing: 0;
  font-variant-numeric: tabular-nums;
  width: 100%;
}

.grid th,
.grid td {
  padding: 0.25em 0.4em;
  text-align: right;
  white-space: nowrap;
  border-bottom: 1px solid var(--color-line);
}

/* Kopfzeile und erste Spalte bleiben beim Scrollen stehen. */
.grid thead th {
  position: sticky;
  top: 0;
  z-index: 2;
  background: var(--color-surface);
  border-bottom: 2px solid var(--color-text);
}

.grid tbody th {
  position: sticky;
  left: 0;
  z-index: 1;
  text-align: left;
  font-weight: 700;
  background: var(--color-surface);
}

.grid .corner {
  left: 0;
  z-index: 3;
  text-align: left;
}

.grid .has-separator > * {
  border-top: 2px solid var(--color-text);
}

.grid td {
  cursor: pointer;
}

.grid td.summary {
  cursor: default;
  font-weight: 700;
}

.grid td:focus-visible {
  outline: 3px solid var(--color-text);
  outline-offset: -3px;
}

.grid .is-cross {
  box-shadow: inset 0 0 0 999px rgba(16, 34, 46, 0.05);
}

.grid .is-active {
  outline: 3px solid var(--color-text);
  outline-offset: -3px;
}

.grid .is-marked {
  background: var(--color-secondary);
}

.grid .unreliable {
  font-style: italic;
}

.grid .warmest {
  color: var(--color-max);
  font-weight: 700;
}

.grid .coldest {
  color: var(--color-min);
  font-weight: 700;
}

.year-button {
  padding: 0;
  font: inherit;
  font-weight: 700;
  color: var(--color-primary);
  background: none;
  border: 0;
  cursor: pointer;
}
</style>
