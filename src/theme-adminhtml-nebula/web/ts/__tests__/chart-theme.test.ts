import { afterEach, describe, expect, it } from 'vitest';
import { readChartTheme } from '../chart-theme';

describe('readChartTheme', () => {
    afterEach(() => {
        document.documentElement.removeAttribute('style');
    });

    it('returns six series colours and the named tokens', () => {
        const root = document.documentElement;
        for (let index = 1; index <= 6; index++) {
            root.style.setProperty(`--nebula-chart-${index}`, ` #00000${index} `);
        }
        root.style.setProperty('--nebula-chart-grid', 'rgba(0, 0, 0, 0.1)');
        root.style.setProperty('--nebula-chart-text', '#64748b');

        const theme = readChartTheme();

        expect(theme.series).toEqual(['#000001', '#000002', '#000003', '#000004', '#000005', '#000006']);
        expect(theme.grid).toBe('rgba(0, 0, 0, 0.1)');
        expect(theme.text).toBe('#64748b');
    });
});
