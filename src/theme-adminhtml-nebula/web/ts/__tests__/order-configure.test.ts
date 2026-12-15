/**
 * The order-create Configure dialog's contract: the draft becomes core's own add-to-cart fields under the picker
 * row, and nothing is posted while a choice core would refuse is still open.
 */

import { describe, expect, it } from 'vitest';
import {
    availableValues,
    buyRequestFields,
    dateParts,
    draftErrors,
    initialDraft,
    type ConfigurableSection,
    type ConfigureProduct,
} from '../components/order-configure';

const configurable: ConfigurableSection = {
    kind: 'configurable',
    attributes: [
        { id: '93', label: 'Color', values: [{ id: '50', label: 'Blue' }, { id: '58', label: 'Red' }] },
        { id: '144', label: 'Size', values: [{ id: '167', label: 'S' }, { id: '168', label: 'M' }] },
    ],
    variants: [
        { values: { '93': '50', '144': '167' }, salable: true },
        { values: { '93': '50', '144': '168' }, salable: false },
        { values: { '93': '58', '144': '168' }, salable: true },
    ],
};

function product(sections: ConfigureProduct['sections']): ConfigureProduct {
    return { id: '1', name: 'Product', sku: 'P', type: 'simple', sections };
}

describe('configurable', () => {
    it('offers only values some salable variant has with the other choices', () => {
        expect(availableValues(configurable, {}, '144')).toEqual(['167', '168']);
        expect(availableValues(configurable, { '93': '50' }, '144')).toEqual(['167']);
        expect(availableValues(configurable, { '144': '168' }, '93')).toEqual(['58']);
    });

    it('names each missing attribute and refuses a combination that is not for sale', () => {
        const p = product([configurable]);
        const draft = initialDraft(p);
        expect(draftErrors(p, draft)).toEqual(['Choose a value for Color.', 'Choose a value for Size.']);

        draft.superAttribute = { '93': '50', '144': '168' };
        expect(draftErrors(p, draft)).toEqual(['This combination is not available.']);
    });

    it('posts super_attribute under the picker row', () => {
        const p = product([configurable]);
        const draft = initialDraft(p);
        draft.superAttribute = { '93': '58', '144': '168' };

        expect(buyRequestFields(p, draft, '3')).toEqual({
            'item[3][super_attribute][93]': '58',
            'item[3][super_attribute][144]': '168',
        });
    });
});

describe('bundle', () => {
    const selection = (id: string, isDefault: boolean, salable = true) => ({
        id, name: 'S' + id, sku: 's' + id, price: '', qty: 2, canChangeQty: true, isDefault, salable,
    });
    const bundle = product([{
        kind: 'bundle',
        options: [
            { id: '1', title: 'Ball', input: 'radio', required: true, selections: [selection('11', false), selection('12', true)] },
            { id: '2', title: 'Extras', input: 'checkbox', required: false, selections: [selection('21', true), selection('22', true, false)] },
            { id: '3', title: 'Strap', input: 'select', required: true, selections: [selection('31', false)] },
        ],
    }]);

    it('starts from the salable defaults with their quantity', () => {
        const draft = initialDraft(bundle);

        expect(draft.bundleOption).toEqual({ '1': ['12'], '2': ['21'], '3': [] });
        expect(draft.bundleQty['1']).toBe(2);
    });

    it('names a required option left empty', () => {
        expect(draftErrors(bundle, initialDraft(bundle))).toEqual(['Choose a product for Strap.']);
    });

    it('posts one selection with its quantity, or a list for a many-choice option', () => {
        const draft = initialDraft(bundle);
        draft.bundleOption['3'] = ['31'];

        expect(buyRequestFields(bundle, draft, '0')).toEqual({
            'item[0][bundle_option][1]': '12',
            'item[0][bundle_option_qty][1]': '2',
            'item[0][bundle_option][2][0]': '21',
            'item[0][bundle_option][3]': '31',
            'item[0][bundle_option_qty][3]': '1',
        });
    });
});

describe('grouped', () => {
    const grouped = product([{
        kind: 'grouped',
        children: [
            { id: '5', name: 'A', sku: 'a', price: '', qty: 1, salable: true },
            { id: '6', name: 'B', sku: 'b', price: '', qty: 3, salable: false },
        ],
    }]);

    it('pre-fills each salable child and zeroes the rest', () => {
        expect(initialDraft(grouped).groupedQty).toEqual({ '5': 1, '6': 0 });
    });

    it('refuses an all-zero group and posts super_group otherwise', () => {
        const draft = initialDraft(grouped);
        draft.groupedQty['5'] = 0;
        expect(draftErrors(grouped, draft)).toEqual(['Enter a quantity for at least one product.']);

        draft.groupedQty['5'] = 4;
        expect(buyRequestFields(grouped, draft, '1')).toEqual({ 'item[1][super_group][5]': '4', 'item[1][super_group][6]': '0' });
    });
});

describe('downloadable', () => {
    const downloadable = product([{ kind: 'downloadable', title: 'Links', links: [{ id: '7', title: 'PDF', price: '' }, { id: '8', title: 'EPUB', price: '' }] }]);

    it('needs a link and posts the chosen ones', () => {
        const draft = initialDraft(downloadable);
        expect(draftErrors(downloadable, draft)).toEqual(['Choose at least one link.']);

        draft.links = ['8'];
        expect(buyRequestFields(downloadable, draft, '2')).toEqual({ 'item[2][links][0]': '8' });
    });
});

describe('custom options', () => {
    const option = (id: string, type: string, required: boolean, maxCharacters = 0) => ({
        id, title: 'O' + id, type, required, maxCharacters, price: '', values: [],
    });
    const custom = (time24h: boolean) => product([{
        kind: 'custom_options',
        time24h,
        options: [
            option('1', 'field', true, 5),
            option('2', 'checkbox', false),
            option('3', 'date_time', false),
            option('4', 'file', false),
        ],
    }]);

    it('names a required option left empty and text over its limit', () => {
        const p = custom(true);
        const draft = initialDraft(p);
        expect(draftErrors(p, draft)).toEqual(['Fill in O1.']);

        draft.options['1'] = 'toolong';
        expect(draftErrors(p, draft)).toEqual(['O1 takes at most 5 characters.']);
    });

    it('refuses a required file option rather than posting the row without it', () => {
        const p = product([{ kind: 'custom_options', time24h: true, options: [option('9', 'file', true)] }]);

        expect(draftErrors(p, initialDraft(p))).toEqual(['O9 takes a file, which cannot be attached from the order screen.']);
    });

    it('posts text, value lists and date parts, and leaves out what was not filled', () => {
        const p = custom(true);
        const draft = initialDraft(p);
        draft.options = { '1': 'Hi', '2': ['21', '22'], '3': '2026-09-26T14:05' };

        expect(buyRequestFields(p, draft, '0')).toEqual({
            'item[0][options][1]': 'Hi',
            'item[0][options][2][0]': '21',
            'item[0][options][2][1]': '22',
            'item[0][options][3][year]': '2026',
            'item[0][options][3][month]': '9',
            'item[0][options][3][day]': '26',
            'item[0][options][3][hour]': '14',
            'item[0][options][3][minute]': '5',
        });
    });

    it('posts a 12-hour store time as hour plus day_part, the way core reads it', () => {
        expect(dateParts('14:05', false)).toEqual({ hour: '2', minute: '5', day_part: 'pm' });
        expect(dateParts('00:30', false)).toEqual({ hour: '12', minute: '30', day_part: 'am' });
        expect(dateParts('12:00', false)).toEqual({ hour: '12', minute: '0', day_part: 'pm' });
    });
});
