import { beforeEach, describe, expect, it } from 'vitest';
import { createBundleOptions, type BundleOption, type BundleSelection } from '../pages/bundle-options';

/**
 * The bundle builder's rules: what it posts to core, how products move, and the price range and problems it shows.
 */

beforeEach(() => {
    (window as any).Alpine = { store: () => undefined, data: () => undefined };
});

function selection(id: number, extra: Partial<BundleSelection> = {}): BundleSelection {
    return {
        selection_id: String(100 + id),
        product_id: id,
        name: 'P' + String(id),
        sku: 'SKU' + String(id),
        price: 0,
        price_type: 0,
        qty: 1,
        is_default: false,
        can_change_qty: false,
        catalog_price: id * 10,
        in_stock: true,
        enabled: true,
        ...extra,
    };
}

function builder(options: BundleOption[], dynamicPrice = true) {
    return createBundleOptions({ existingOptions: options, searchUrl: '/s', formKey: 'k', currency: '€', dynamicPrice }) as any;
}

function ball(): BundleOption {
    return {
        option_id: '1',
        title: 'Ball',
        type: 'radio',
        required: true,
        selections: [selection(1, { is_default: true }), selection(2), selection(3)],
    };
}

function extras(): BundleOption {
    return { option_id: '2', title: 'Extras', type: 'checkbox', required: false, selections: [selection(4), selection(5)] };
}

const posted = (b: any): Record<string, unknown> =>
    Object.fromEntries(b.serialize().map((p: { name: string; value: unknown }) => [p.name, p.value]));

describe('what the builder posts', () => {
    it('posts the section marker and positions in on-screen order', () => {
        const b = builder([ball(), extras()]);
        b.moveOption(b.visibleOptions[1], -1);
        b.moveSelection(b.visibleOptions[1], b.visibleOptions[1].selections[2], -1);
        const p = posted(b);

        expect(p['nebula_sections[]']).toBe('bundle');
        expect(p['bundle_options[bundle_options][0][title]']).toBe('Extras');
        expect(p['bundle_options[bundle_options][0][position]']).toBe(1);
        expect(p['bundle_options[bundle_options][1][position]']).toBe(2);
        expect(p['bundle_options[bundle_options][1][bundle_selections][1][product_id]']).toBe(3);
        expect(p['bundle_options[bundle_options][1][bundle_selections][1][position]']).toBe(2);
    });

    it('never posts "shopper can change qty" for a many-choice option, as core ignores it there', () => {
        const option = extras();
        option.selections[0]!.can_change_qty = true;
        expect(posted(builder([option]))['bundle_options[bundle_options][0][bundle_selections][0][selection_can_change_qty]']).toBe('0');
    });
});

describe('moving products', () => {
    it('moving to another option deletes it here and adds it there without a selection id', () => {
        const b = builder([ball(), extras()]);
        const [from, to] = b.visibleOptions;
        b.moveSelectionTo(from, from.selections[1], to._key);

        expect(from.selections[1].delete).toBe('1');
        const moved = to.selections[to.selections.length - 1];
        expect(moved.product_id).toBe(2);
        expect(moved.selection_id).toBe('');
    });

    it('does not add a product twice to one option', () => {
        const b = builder([ball(), { ...extras(), selections: [selection(2)] }]);
        const [from, to] = b.visibleOptions;
        b.moveSelectionTo(from, from.selections[1], to._key);

        expect(to.selections).toHaveLength(1);
        expect(from.selections[1].delete).toBe('');
    });

    it('switching to one choice keeps only the first default', () => {
        const option = extras();
        option.selections.forEach((s) => (s.is_default = true));
        const b = builder([option]);
        b.setType(b.visibleOptions[0], 'radio');

        expect(b.visibleOptions[0].selections.map((s: BundleSelection) => s.is_default)).toEqual([true, false]);
    });
});

describe('price range and problems', () => {
    it('a dynamic bundle ranges from the cheapest required choice to every choice at its most', () => {
        const b = builder([ball(), extras()]);
        // required ball: 10..30; optional extras: 0..(40+50)
        expect(b.priceRange).toEqual({ min: 10, max: 120 });
    });

    it('a fixed bundle adds percent selections as a share of its base price', () => {
        const option = ball();
        option.selections = [selection(1, { price: 10, price_type: 1, is_default: true })];
        const b = builder([option], false);
        b.basePrice = 200;
        expect(b.priceRange).toEqual({ min: 220, max: 220 });
    });

    it('reports a required option with no default and an out-of-stock product', () => {
        const option = ball();
        option.selections[0]!.is_default = false;
        option.selections[1]!.in_stock = false;
        const texts = builder([option]).problems.map((p: { text: string }) => p.text);

        expect(texts).toContain('Ball is required but has no default.');
        expect(texts).toContain('P2 in Ball is out of stock.');
    });

    it('reports an option with no products as an error first', () => {
        const problems = builder([{ ...ball(), selections: [] }]).problems;
        expect(problems[0]).toEqual({ level: 'error', text: 'Ball has no products, so it will not be saved.' });
    });

    it('blocks the save on an error but not on a warning', () => {
        const warningOnly = ball();
        warningOnly.selections[0]!.is_default = false;
        expect(builder([warningOnly]).validate()).toBe(true);
        expect(builder([{ ...ball(), title: '' }]).validate()).toBe(false);
    });
});

describe('drag and drop', () => {
    const names = (b: any, i: number): string[] => b.visibleSelections(b.visibleOptions[i]).map((s: BundleSelection) => s.name);

    it('dropping an option reorders the options, and the posted positions follow', () => {
        const b = builder([ball(), extras()]);
        b.dropOption(1, 0);

        expect(b.visibleOptions.map((o: BundleOption) => o.title)).toEqual(['Extras', 'Ball']);
        expect(posted(b)['bundle_options[bundle_options][0][title]']).toBe('Extras');
    });

    it('counts drop positions among the visible options, skipping one marked for deletion', () => {
        const gone: BundleOption = { ...extras(), option_id: '3', title: 'Gone' };
        const b = builder([ball(), gone, extras()]);
        b.removeOption(b.visibleOptions[1]);
        b.dropOption(1, 0);

        expect(b.visibleOptions.map((o: BundleOption) => o.title)).toEqual(['Extras', 'Ball']);
    });

    it('dropping a product within its option reorders it', () => {
        const b = builder([ball()]);
        b.dropSelection(b.visibleOptions[0]._key, 0, b.visibleOptions[0]._key, 2);

        expect(names(b, 0)).toEqual(['P2', 'P3', 'P1']);
        expect(posted(b)['bundle_options[bundle_options][0][bundle_selections][2][product_id]']).toBe(1);
    });

    it('dropping a product on another option moves it there, at the drop position, as a new selection', () => {
        const b = builder([ball(), extras()]);
        const moved = b.dropSelection(b.visibleOptions[0]._key, 1, b.visibleOptions[1]._key, 1);

        expect(moved).toBe(true);
        expect(names(b, 0)).toEqual(['P1', 'P3']);
        expect(names(b, 1)).toEqual(['P4', 'P2', 'P5']);
        const copy = b.visibleSelections(b.visibleOptions[1])[1];
        expect(copy.selection_id).toBe('');
        expect(b.visibleOptions[0].selections.find((s: BundleSelection) => s.product_id === 2).delete).toBe('1');
    });

    it('refuses a drop on an option that already holds the product', () => {
        const b = builder([ball(), { ...extras(), selections: [selection(2), selection(5)] }]);
        const moved = b.dropSelection(b.visibleOptions[0]._key, 1, b.visibleOptions[1]._key, 0);

        expect(moved).toBe(false);
        expect(names(b, 0)).toEqual(['P1', 'P2', 'P3']);
        expect(names(b, 1)).toEqual(['P2', 'P5']);
    });
});

describe('option description and picture', () => {
    it('posts each option\'s description and picture beside its title, a new option\'s too', () => {
        const b = builder([{ ...ball(), description: 'Pick one', image: 'wysiwyg/ball.jpg', image_url: 'https://s/media/wysiwyg/ball.jpg' }]);
        b.addOption();
        const p = posted(b);

        expect(p['bundle_options[bundle_options][0][nebula_description]']).toBe('Pick one');
        expect(p['bundle_options[bundle_options][0][nebula_image]']).toBe('wysiwyg/ball.jpg');
        expect(p['bundle_options[bundle_options][1][nebula_description]']).toBe('');
        expect(p['bundle_options[bundle_options][1][nebula_image]']).toBe('');
    });

    it('takes the picture from the media picker, and keeps it when the picker is cancelled', async () => {
        const b = builder([ball()]);
        const picks: Array<{ src: string } | null> = [{ src: 'https://s/media/wysiwyg/new.jpg' }, null];
        (window as any).NebulaMedia = { open: async () => picks.shift() };

        await b.pickImage(b.visibleOptions[0]);
        expect(b.visibleOptions[0].image).toBe('https://s/media/wysiwyg/new.jpg');
        expect(b.visibleOptions[0].image_url).toBe('https://s/media/wysiwyg/new.jpg');

        await b.pickImage(b.visibleOptions[0]);
        expect(b.visibleOptions[0].image).toBe('https://s/media/wysiwyg/new.jpg');

        b.clearImage(b.visibleOptions[0]);
        expect(posted(b)['bundle_options[bundle_options][0][nebula_image]']).toBe('');
    });
});

describe('option view', () => {
    it('posts each option\'s view only when the storefront renders views, auto for a new option', () => {
        const withViews = createBundleOptions({
            existingOptions: [{ ...ball(), view: 'chips' }], searchUrl: '/s', formKey: 'k', optionViews: true,
        }) as any;
        withViews.addOption();
        const p = posted(withViews);
        expect(p['bundle_options[bundle_options][0][nebula_view]']).toBe('chips');
        expect(p['bundle_options[bundle_options][1][nebula_view]']).toBe('auto');

        expect(posted(builder([{ ...ball(), view: 'rows' }]))).not.toHaveProperty('bundle_options[bundle_options][0][nebula_view]');
    });
});
