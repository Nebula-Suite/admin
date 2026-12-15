import { describe, expect, it } from 'vitest';
import { summarize } from '../fields/store-scope';

const text = {
    all: 'All store views',
    none: 'None yet',
    some: '%1 of %2 store views: %3',
    more: '%1 and %2 more',
};

describe('store scope summary', () => {
    it('reports All regardless of picked names', () => {
        expect(summarize(['English'], true, 4, text)).toBe('All store views');
    });

    it('reports an empty pick', () => {
        expect(summarize([], false, 4, text)).toBe('None yet');
    });

    it('lists up to three names in full', () => {
        expect(summarize(['NL', 'EN', 'DE'], false, 4, text)).toBe('3 of 4 store views: NL, EN, DE');
    });

    it('folds the rest into a count past three', () => {
        expect(summarize(['NL', 'EN', 'DE', 'FR', 'ES'], false, 6, text)).toBe('5 of 6 store views: NL, EN, DE and 2 more');
    });
});
