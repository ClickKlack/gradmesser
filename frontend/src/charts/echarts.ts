/**
 * Apache ECharts nur mit den Teilen, die gebraucht werden (SPEC 3.2). Wird
 * erst beim ersten Diagramm geladen, damit Start und Erfassung schnell bleiben.
 */
import { LineChart } from 'echarts/charts';
import { GridComponent, MarkLineComponent, TooltipComponent } from 'echarts/components';
import { init, use } from 'echarts/core';
import { SVGRenderer } from 'echarts/renderers';

use([LineChart, GridComponent, MarkLineComponent, TooltipComponent, SVGRenderer]);

export { init };
