/**
 * Exposes Chart.js as a browser global (`window.Chart`) the same way the old
 * vendored `chart.min.js` did. Admin dashboard templates read it off window.
 */

import { Chart, registerables } from 'chart.js';
import { readChartTheme } from './chart-theme';
import type { NebulaChartThemeValues } from './chart-theme';

Chart.register(...registerables);

type ChartCtor = typeof Chart;

declare global {
    interface Window {
        Chart: ChartCtor;
        NebulaChartTheme: { read: (element?: Element) => NebulaChartThemeValues };
    }
}

window.Chart = Chart;
window.NebulaChartTheme = { read: readChartTheme };
