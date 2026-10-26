/**
 * The one Chart.js theme. Values live in tokens.css as plain custom properties with a `.dark`
 * override, because getComputedStyle() cannot resolve light-dark(). Free and Pro charts both
 * read them through `window.NebulaChartTheme`.
 */

export interface NebulaChartThemeValues {
    /** Series colours, in order. */
    series: string[];
    line: string;
    fill: string;
    grid: string;
    text: string;
    tooltipBg: string;
    tooltipText: string;
    pointBorder: string;
}

const SERIES_COUNT = 6;

/**
 * Resolves the chart theme for the current colour scheme.
 *
 * @param element Element whose computed style is read; defaults to the document root.
 * @returns Concrete colour strings Chart.js can paint with.
 */
export function readChartTheme(element: Element = document.documentElement): NebulaChartThemeValues {
    const styles = getComputedStyle(element);
    const read = (name: string): string => styles.getPropertyValue(name).trim();
    const series: string[] = [];

    for (let index = 1; index <= SERIES_COUNT; index++) {
        series.push(read(`--nebula-chart-${index}`));
    }

    return {
        series,
        line: read('--nebula-chart-line'),
        fill: read('--nebula-chart-fill'),
        grid: read('--nebula-chart-grid'),
        text: read('--nebula-chart-text'),
        tooltipBg: read('--nebula-chart-tooltip-bg'),
        tooltipText: read('--nebula-chart-tooltip-text'),
        pointBorder: read('--nebula-chart-point-border'),
    };
}
