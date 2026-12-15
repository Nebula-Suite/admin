/**
 * The guidance around a custom option's SKU field (#78).
 *
 * The field is named SKU and is not one: `AbstractType::getOptionSku()` appends it to
 * the product's own with a `-`, so `MP011401` ordered with a value SKU of `RED` is
 * recorded as `MP011401-RED`. Nothing validates it against the catalogue and core says
 * nothing about it on the screen either.
 *
 * Three behaviours come out of that, and the interesting one is the third:
 *
 *   - suggestions are the fragments this product already uses, not products;
 *   - a fragment another option already uses is a warning, never a block, because
 *     both options being chosen composes to `SKU-RED-RED`, which is odd but legal;
 *   - a duplicate WITHIN one option stays the hard block it already was.
 */

import { beforeEach, describe, expect, it } from 'vitest';
import { createCustomOptions } from '../pages/custom-options';

function value(sku: string, title = 'A value'): Record<string, unknown> {
    return { option_type_id: null, title, price: '', price_type: 'fixed', sku, sort_order: 1 };
}

function option(title: string, sku: string, valueSkus: string[]): Record<string, unknown> {
    return {
        option_id: 1,
        title,
        type: valueSkus.length ? 'drop_down' : 'field',
        is_require: 1,
        sort_order: 1,
        price: '',
        price_type: 'fixed',
        sku,
        max_characters: '',
        file_extension: '',
        values: valueSkus.map((s) => value(s)),
    };
}

function build(options: Array<Record<string, unknown>> = [], productSku = 'MP011401') {
    return createCustomOptions({ existingOptions: options as never, productSku });
}

beforeEach(() => {
    document.body.innerHTML = '';
});

describe('SKU suggestions', () => {
    it('offers every fragment already on the product, deduped and sorted', () => {
        const state = build([option('Colour', '', ['RED', 'BLUE']), option('Trim', 'TRIM', ['RED'])]);

        expect(state.skuSuggestions).toEqual(['BLUE', 'RED', 'TRIM']);
    });

    it('skips the option being edited, whose values are in the wizard instead', () => {
        const state = build([option('Colour', '', ['RED', 'BLUE']), option('Trim', 'TRIM', [])]);

        state.openWizard(0);

        expect(state.skuSuggestions).toEqual(['BLUE', 'RED', 'TRIM']);
    });

    it('offers what the wizard itself has typed, so a second row can reuse it', () => {
        const state = build();

        state.selectType('drop_down');
        state.optionValues[0]!.sku = 'XL';

        expect(state.skuSuggestions).toEqual(['XL']);
    });

    it('drops blanks rather than offering an empty suggestion', () => {
        const state = build([option('Colour', '', ['RED', '', '  '])]);

        expect(state.skuSuggestions).toEqual(['RED']);
    });
});

describe('cross-option clashes', () => {
    it('names the option a fragment is already used by', () => {
        const state = build([option('Colour', '', ['RED'])]);

        state.selectType('drop_down');
        state.optionValues[0]!.sku = 'RED';

        expect(state.skuClashes).toEqual([{ sku: 'RED', option: 'Colour' }]);
        expect(state.skuWarning).toBe('RED is also used by the option Colour.');
    });

    it('warns without blocking, because both chosen composes to a legal SKU', () => {
        const state = build([option('Colour', '', ['RED'])]);

        state.selectType('drop_down');
        state.optionTitle = 'Trim';
        state.optionValues[0]!.title = 'Red';
        state.optionValues[0]!.sku = 'RED';

        expect(state.skuWarning).not.toBe('');
        expect(state.canSave).toBe(true);
    });

    it('still blocks a duplicate within the one option', () => {
        const state = build();

        state.selectType('drop_down');
        state.optionTitle = 'Colour';
        state.optionValues[0]!.title = 'Red';
        state.optionValues[0]!.sku = 'RED';
        state.addValue();
        state.optionValues[1]!.title = 'Crimson';
        state.optionValues[1]!.sku = 'RED';

        expect(state.canSave).toBe(false);
        expect(state.validationMessage).toBe('Value SKUs must be unique');
    });

    it('does not report the option being edited against itself', () => {
        const state = build([option('Colour', '', ['RED'])]);

        state.openWizard(0);

        expect(state.skuClashes).toEqual([]);
    });

    it('checks the option-level field for a non-select type', () => {
        const state = build([option('Colour', '', ['RED'])]);

        state.selectType('field');
        state.optionSku = 'RED';

        expect(state.skuWarning).toBe('RED is also used by the option Colour.');
    });
});

describe('the composed example', () => {
    it('shows the product SKU with the fragment appended', () => {
        expect(build().skuExample('RED')).toBe('MP011401-RED');
    });

    it('falls back to a sample fragment so the shape is visible before anything is typed', () => {
        expect(build().skuExample('')).toBe('MP011401-RED');
    });

    it('prefers the SKU on the form, which is the only one a new product has', () => {
        document.body.innerHTML = '<input id="nebula-eav-sku" value="MP230084">';

        expect(build().skuExample('XL')).toBe('MP230084-XL');
    });

    it('uses the first value that has a fragment for the values table', () => {
        const state = build();

        state.selectType('drop_down');
        state.addValue();
        state.optionValues[1]!.sku = 'BLUE';

        expect(state.valuesSkuExample).toBe('MP011401-BLUE');
    });
});
