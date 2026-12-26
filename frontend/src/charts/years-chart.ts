import type { ReadingField, YearRow } from '../api/history';
import { formatTenths } from '../format';

/** Farben aus SPEC 6.2; die Diagrammbibliothek kann keine CSS-Variablen lesen. */
const FIELD_COLORS: { [field in ReadingField]: string } = {
  current: '#0b4a6f',
  min: '#184f94',
  max: '#8a3600',
};
const TEXT = '#10222e';
const LINE = '#d5e0e6';
const COMPARISON = '#6b7f8b';

export interface YearsChartInput {
  years: YearRow[];
  field: ReadingField;
  /** Jahr des angezeigten Stichtags, wird hervorgehoben. */
  year: number;
  meanTenths: number | null;
  meanLabel: string;
  seriesName: string;
}

interface TooltipParam {
  value: [number, number | null];
}

/** Gradzahl mit Komma für die Achse: „−5“, „2,5“. */
function axisDegrees(value: number): string {
  return String(value).replace('-', '\u2212').replace('.', ',');
}

function tooltip(params: TooltipParam[] | TooltipParam): string {
  const first = Array.isArray(params) ? params[0] : params;
  if (first === undefined) {
    return '';
  }
  const [year, degrees] = first.value;
  return `${year}: ${formatTenths(degrees === null ? null : Math.round(degrees * 10))}`;
}

/**
 * Linien nach SPEC 6.2: Hauptlinie 4 px, Vergleich gepunktet 3 px.
 *
 * Verlauf eines Stichtags über alle Jahre (A1). Immer nur eine Messgröße, weil
 * Stichtagswert und NT farblich zu nah beieinander liegen (Prüfung der Farben).
 * Lücken bleiben Lücken: Ein fehlendes Jahr wird nicht überbrückt.
 */
export function yearsChartOption(input: YearsChartInput) {
  const key = `${input.field}_tenths` as const;
  const color = FIELD_COLORS[input.field];
  const data = input.years.map((row) => {
    const tenths = row[key];
    const point: [number, number | null] = [row.year, tenths === null ? null : tenths / 10];
    return row.year === input.year
      ? { value: point, symbolSize: 14, itemStyle: { borderColor: '#ffffff', borderWidth: 2 } }
      : { value: point };
  });
  const years = input.years.map((row) => row.year);

  return {
    animation: false,
    grid: { left: 56, right: 16, top: 32, bottom: 36 },
    textStyle: { fontFamily: "'Source Sans 3', Verdana, sans-serif", color: TEXT, fontSize: 14 },
    tooltip: { trigger: 'axis', formatter: tooltip },
    xAxis: {
      type: 'value',
      min: years.length > 0 ? Math.min(...years) : undefined,
      max: years.length > 0 ? Math.max(...years) : undefined,
      minInterval: 1,
      axisLabel: { color: TEXT, fontSize: 16, formatter: (value: number) => String(value) },
      axisLine: { lineStyle: { color: COMPARISON } },
      splitLine: { show: false },
    },
    yAxis: {
      type: 'value',
      scale: true,
      axisLabel: {
        color: TEXT,
        fontSize: 16,
        formatter: (value: number) => `${axisDegrees(value)} °`,
      },
      splitLine: { lineStyle: { color: LINE } },
    },
    series: [
      {
        name: input.seriesName,
        type: 'line',
        data,
        connectNulls: false,
        color,
        lineStyle: { width: 4 },
        symbol: 'circle',
        symbolSize: 8,
        markLine:
          input.meanTenths === null
            ? undefined
            : {
                silent: true,
                symbol: 'none',
                lineStyle: { color: COMPARISON, type: 'dotted', width: 3 },
                label: {
                  formatter: input.meanLabel,
                  color: TEXT,
                  fontSize: 16,
                  position: 'insideStartTop',
                  backgroundColor: '#ffffff',
                  padding: [2, 4],
                },
                data: [{ yAxis: input.meanTenths / 10 }],
              },
      },
    ],
  };
}
