/**
 * The Downloadable Information section's save contract.
 *
 * Magento's `Helper\Plugin\Downloadable` rebuilds every link and sample from the post, so the
 * post IS the new state. Three things follow and are pinned here: an untouched section posts
 * back what it was given (ids, stored sort order, stored files as `old`); the section marker
 * is always present, so an emptied list reads as empty rather than as "not on the page"; and
 * the checks core runs on save are run first, beside the row.
 */

import { beforeEach, describe, expect, it } from 'vitest';
import { createDownloadableLinks, urlHost, type DownloadableConfig } from '../components/catalog/downloadable-links';
import type { SerializedPair } from '../types';

const storedFile = { file: '/g/u/guide.pdf', name: 'guide.pdf', size: 2048, status: 'old' as const, url: '', missing: false };

function config(overrides: Partial<DownloadableConfig> = {}): DownloadableConfig {
    return {
        links: [
            {
                link_id: '7', title: 'Guide', price: '4.00', number_of_downloads: 0, is_shareable: '2',
                type: 'file', link_url: '', file: storedFile, sample_type: 'url',
                sample_url: 'https://example.com/s.pdf', sample_file: null, sort_order: 20,
            },
            {
                link_id: '8', title: 'Extras', price: '0.00', number_of_downloads: 3, is_shareable: '1',
                type: 'url', link_url: 'https://example.com/x.zip', file: null, sample_type: 'file',
                sample_url: '', sample_file: null, sort_order: 10,
            },
        ],
        samples: [
            { sample_id: '31', title: 'Chapter 1', type: 'file', sample_url: '', file: storedFile, sort_order: 0 },
        ],
        linksTitle: 'Links',
        samplesTitle: 'Samples',
        linksPurchasedSeparately: true,
        domains: ['example.com'],
        uploadUrl: '/admin/downloadable_file/upload/',
        formKey: 'fk',
        ...overrides,
    };
}

function toMap(pairs: SerializedPair[]): Record<string, string> {
    const map: Record<string, string> = {};
    for (const pair of pairs) map[pair.name] = String(pair.value);
    return map;
}

beforeEach(() => {
    (window as unknown as { Nebula: Record<string, unknown> }).Nebula = { confirm: async () => true };
});

describe('serialize, untouched', () => {
    it('posts each stored row back with its id, stored sort order and stored file', () => {
        const posted = toMap(createDownloadableLinks(config()).serialize());

        expect(posted['downloadable[link][0][link_id]']).toBe('7');
        expect(posted['downloadable[link][0][sort_order]']).toBe('20');
        expect(posted['downloadable[link][0][file][0][file]']).toBe('/g/u/guide.pdf');
        expect(posted['downloadable[link][0][file][0][status]']).toBe('old');
        expect(posted['downloadable[link][0][is_unlimited]']).toBe('1');
        expect(posted['downloadable[link][0][number_of_downloads]']).toBe('0');
        expect(posted['downloadable[link][0][sample][type]']).toBe('url');
        expect(posted['downloadable[link][0][sample][url]']).toBe('https://example.com/s.pdf');
        expect(posted['downloadable[link][1][link_id]']).toBe('8');
        expect(posted['downloadable[link][1][sort_order]']).toBe('10');
        expect(posted['downloadable[link][1][number_of_downloads]']).toBe('3');
        expect(posted['downloadable[link][1][is_shareable]']).toBe('1');
        expect(posted['downloadable[sample][0][sample_id]']).toBe('31');
        expect(posted['downloadable[sample][0][sort_order]']).toBe('0');
        expect(posted['downloadable[sample][0][file][0][status]']).toBe('old');
    });

    it('posts only the resource its type names', () => {
        const posted = toMap(createDownloadableLinks(config()).serialize());

        expect(posted).not.toHaveProperty('downloadable[link][0][link_url]');
        expect(posted).not.toHaveProperty('downloadable[link][1][file][0][file]');
        expect(posted['downloadable[link][1][link_url]']).toBe('https://example.com/x.zip');
        expect(posted, 'a link with no sample posts no sample type').not.toHaveProperty('downloadable[link][1][sample][type]');
    });

    it('posts the three product attributes, is_downloadable and the section marker', () => {
        const pairs = createDownloadableLinks(config({ linksPurchasedSeparately: false })).serialize();
        const posted = toMap(pairs);

        expect(pairs).toContainEqual({ name: 'nebula_sections[]', value: 'downloadable' });
        expect(posted['product[is_downloadable]']).toBe('1');
        expect(posted['product[links_title]']).toBe('Links');
        expect(posted['product[samples_title]']).toBe('Samples');
        expect(posted['product[links_purchased_separately]']).toBe('0');
    });

    it('posts no use-default flags in the default scope', () => {
        const names = createDownloadableLinks(config()).serialize().map((p) => p.name);

        expect(names.some((n) => n.includes('use_default'))).toBe(false);
    });
});

describe('serialize, after edits', () => {
    it('keeps the marker and posts no rows when every row is removed', async () => {
        const state = createDownloadableLinks(config());
        await state.removeRow('links', 1);
        await state.removeRow('links', 0);
        await state.removeRow('samples', 0);

        const pairs = state.serialize();

        expect(pairs).toContainEqual({ name: 'nebula_sections[]', value: 'downloadable' });
        expect(pairs.some((p) => p.name.startsWith('downloadable['))).toBe(false);
        expect(state.willBecomeVirtual).toBe(true);
    });

    it('posts a new row without an id, so core creates rather than looks it up', () => {
        const state = createDownloadableLinks(config({ links: [], samples: [] }));
        state.addLink();
        state.addSample();

        const names = state.serialize().map((p) => p.name);

        expect(names).not.toContain('downloadable[link][0][link_id]');
        expect(names).not.toContain('downloadable[sample][0][sample_id]');
        expect(names).toContain('downloadable[link][0][title]');
    });

    it('places a new row after the stored ones, whatever gaps their sort order has', () => {
        const state = createDownloadableLinks(config());
        state.addLink();
        state.addSample();

        const posted = toMap(state.serialize());

        expect(posted['downloadable[link][2][sort_order]']).toBe('21');
        expect(posted['downloadable[sample][1][sort_order]']).toBe('1');
    });

    it('renumbers sort order from the new position once rows are moved', () => {
        const state = createDownloadableLinks(config());
        state.moveRow('links', 1, 0);

        const posted = toMap(state.serialize());

        expect(posted['downloadable[link][0][link_id]']).toBe('8');
        expect(posted['downloadable[link][0][sort_order]']).toBe('1');
        expect(posted['downloadable[link][1][link_id]']).toBe('7');
        expect(posted['downloadable[link][1][sort_order]']).toBe('2');
        expect(posted['downloadable[sample][0][sort_order]'], 'samples were not moved').toBe('0');
    });

    it('ignores a move off either end', () => {
        const state = createDownloadableLinks(config());
        state.moveRow('links', 0, -1);
        state.moveRow('links', 1, 2);

        expect(state.links.map((l) => l.link_id)).toEqual(['7', '8']);
        expect(state.linksReordered).toBe(false);
    });

    it('posts zero downloads for an unlimited link whatever the number field holds', () => {
        const state = createDownloadableLinks(config());
        const link = state.links[1]!;
        link.is_unlimited = true;

        expect(toMap(state.serialize())['downloadable[link][1][number_of_downloads]']).toBe('0');
    });

    it('posts use-default flags on a store view, the price one only when price is per website', () => {
        const global = toMap(createDownloadableLinks(config({ isStoreView: true })).serialize());
        const website = toMap(createDownloadableLinks(config({ isStoreView: true, priceIsWebsiteScoped: true })).serialize());

        expect(global['downloadable[link][0][use_default_title]']).toBe('0');
        expect(global).not.toHaveProperty('downloadable[link][0][use_default_price]');
        expect(website['downloadable[link][0][use_default_price]']).toBe('0');
        expect(website['downloadable[sample][0][use_default_title]']).toBe('0');
    });
});

describe('validate', () => {
    it('passes the stored fixture unchanged', () => {
        expect(createDownloadableLinks(config()).validate()).toBe(true);
    });

    it('names the missing title, file and url beside the row', () => {
        const state = createDownloadableLinks(config({ links: [], samples: [] }));
        state.addLink();
        state.addSample();
        const sample = state.samples[0]!;
        sample.type = 'url';

        expect(state.validate()).toBe(false);
        expect(state.links[0]!.errors['title']).toBeTruthy();
        expect(state.links[0]!.errors['link']).toBe('Upload a file.');
        expect(state.links[0]!.errors['sample'], 'a link sample is optional').toBeUndefined();
        expect(sample.errors['sample']).toBe('Enter a URL.');
    });

    it('rejects a domain that is not on the allow-list, in words', () => {
        const state = createDownloadableLinks(config());
        state.links[1]!.link_url = 'https://evil.test/x.zip';

        expect(state.validate()).toBe(false);
        expect(state.links[1]!.errors['link']).toContain('evil.test');
    });

    it('rejects a negative price and a fractional download count', () => {
        const state = createDownloadableLinks(config());
        state.links[0]!.price = '-1';
        state.links[1]!.number_of_downloads = '2.5';

        expect(state.validate()).toBe(false);
        expect(state.links[0]!.errors['price']).toBeTruthy();
        expect(state.links[1]!.errors['number_of_downloads']).toBeTruthy();
    });

    it('accepts an empty store-view title that uses the default', () => {
        const state = createDownloadableLinks(config({ isStoreView: true }));
        state.links[0]!.title = '';
        state.links[0]!.use_default_title = true;

        expect(state.validate()).toBe(true);
    });
});

describe('urlHost', () => {
    it('reads the host of an http(s) URL and refuses anything else', () => {
        expect(urlHost('https://Example.com/a.pdf')).toBe('example.com');
        expect(urlHost('ftp://example.com/a.pdf')).toBe('');
        expect(urlHost('example.com/a.pdf')).toBe('');
    });
});

describe('the downloadable switch', () => {
    function withWeightModel(hasWeight: boolean | null): void {
        const model = hasWeight === null ? null : { hasWeight };
        (window as unknown as { Alpine: unknown }).Alpine = { store: () => ({ get: () => model }) };
    }

    beforeEach(() => withWeightModel(null));

    it('starts off on a product that is not downloadable, and posts no rows', () => {
        const posted = toMap(createDownloadableLinks(config({ links: [], samples: [], isDownloadable: false })).serialize());

        expect(posted['nebula_sections[]']).toBe('downloadable');
        expect(posted['product[is_downloadable]']).toBe('0');
        expect(Object.keys(posted).some((k) => k.startsWith('downloadable['))).toBe(false);
    });

    it('posts the rows and is_downloadable 1 once switched on', () => {
        const section = createDownloadableLinks(config({ isDownloadable: false }));
        section.downloadable = true;
        const posted = toMap(section.serialize());

        expect(posted['product[is_downloadable]']).toBe('1');
        expect(posted['downloadable[link][0][link_id]']).toBe('7');
    });

    it('switched off, posts no rows but keeps them for switching back on', () => {
        const section = createDownloadableLinks(config());
        section.downloadable = false;

        expect(toMap(section.serialize())['product[is_downloadable]']).toBe('0');
        expect(section.serialize().some((p) => p.name.startsWith('downloadable['))).toBe(false);
        expect(section.links).toHaveLength(2);
        expect(section.willBecomeVirtual).toBe(false);
    });

    it('does not validate rows while off', () => {
        const section = createDownloadableLinks(config({ links: [{ title: '' }], samples: [], isDownloadable: false }));

        expect(section.validate()).toBe(true);
    });

    it('is blocked while the weight field says the product has weight, as core blocks it', () => {
        withWeightModel(true);
        const section = createDownloadableLinks(config());

        expect(section.weightBlocks).toBe(true);
        expect(section.active).toBe(false);
        expect(toMap(section.serialize())['product[is_downloadable]']).toBe('0');
    });

    it('follows the weight field when it says no weight', () => {
        withWeightModel(false);

        expect(createDownloadableLinks(config()).active).toBe(true);
    });
});

describe('the summary rail', () => {
    function withPriceField(price: string | null): void {
        const priceModel = { serialize: () => (price === null ? [] : [{ name: 'product[price]', value: price }]) };
        (window as unknown as { Alpine: unknown }).Alpine = {
            store: () => ({ get: () => null, _models: { 'field:price': priceModel } }),
        };
    }

    const texts = (section: ReturnType<typeof createDownloadableLinks>, level: 'error' | 'warning'): string[] =>
        section.problems.filter((p) => p.level === level).map((p) => p.text);

    beforeEach(() => withPriceField('10.00'));

    it('prices from the product price in another section, plus the cheapest link up to every link', () => {
        const section = createDownloadableLinks(config({ links: [{ title: 'A', price: '4.00' }, { title: 'B', price: '6.50' }] }));
        section.readPriceFields();

        expect(section.basePrice).toBe(10);
        expect(section.priceRange).toEqual({ min: 14, max: 20.5 });
    });

    it('prices at the product price alone when links are not sold separately, or there are none', () => {
        const together = createDownloadableLinks(config({ linksPurchasedSeparately: false }));
        together.readPriceFields();
        const empty = createDownloadableLinks(config({ links: [] }));
        empty.readPriceFields();

        expect(together.priceRange).toEqual({ min: 10, max: 10 });
        expect(empty.priceRange).toEqual({ min: 10, max: 10 });
    });

    it('keeps the rendered base price when the price field posts nothing', () => {
        withPriceField(null);
        const section = createDownloadableLinks(config({ basePrice: 3 }));
        section.readPriceFields();

        expect(section.basePrice).toBe(3);
    });

    it('lists the checks core runs on save as errors, naming the row, before any save', () => {
        const section = createDownloadableLinks(config({
            links: [
                { title: '', type: 'url', link_url: '', price: '-1' },
                { title: 'Remote', type: 'url', link_url: 'https://evil.test/x.zip', number_of_downloads: 1.5 },
            ],
            samples: [{ title: 'Preview', type: 'file', file: null }],
        }));

        const errors = texts(section, 'error');
        expect(errors).toContain('Link 1: Enter a title for this link.');
        expect(errors).toContain('Link 1: Enter a URL.');
        expect(errors).toContain('Link 1: Price must be zero or more.');
        expect(errors.some((e) => e.startsWith('Remote: The domain evil.test'))).toBe(true);
        expect(errors).toContain('Remote: Max downloads must be a whole number, zero or more.');
        expect(errors).toContain('Preview: Upload a file.');
        expect(section.validate()).toBe(false);
    });

    it('warns without blocking: a free link sold separately, a missing stored file, a duplicate title', () => {
        const missing = { ...storedFile, missing: true };
        const section = createDownloadableLinks(config({
            links: [
                { link_id: '1', title: 'Guide', price: '0', type: 'file', file: missing },
                { link_id: '2', title: 'guide ', price: '2', type: 'file', file: storedFile },
            ],
            samples: [],
        }));

        const warnings = texts(section, 'warning');
        expect(warnings).toContain('Guide is free while links are sold separately.');
        expect(warnings).toContain('Guide: the stored file is missing from disk.');
        expect(warnings).toContain('Two or more links are called "Guide".');
        expect(texts(section, 'error')).toEqual([]);
        expect(section.validate()).toBe(true);
    });

    it('warns once about prices that are ignored while links are not sold separately', () => {
        const section = createDownloadableLinks(config({ linksPurchasedSeparately: false }));

        expect(texts(section, 'warning')).toEqual([
            '1 link has a price, but links are not sold separately, so customers pay the product price only.',
        ]);
    });

    it('lists errors before warnings, and nothing while the section is off', () => {
        const section = createDownloadableLinks(config({ links: [{ title: 'Free', price: '0', type: 'url', link_url: '' }] }));

        expect(section.problems.map((p) => p.level)).toEqual(['error', 'warning']);
        section.downloadable = false;
        expect(section.problems).toEqual([]);
    });
});
