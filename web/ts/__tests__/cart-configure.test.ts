import { describe, expect, it, vi } from 'vitest';
import { createConfigureDialog } from '../components/configure-dialog';
import {
    buyRequestFieldsUnder,
    draftFromBuyRequest,
    initialDraft,
    keptFileFields,
    type ConfigureProduct,
} from '../components/order-configure';

const selection = (id: string, isDefault: boolean) => ({
    id, name: 'S' + id, sku: 's' + id, price: '', qty: 1, canChangeQty: true, isDefault, salable: true,
});
const option = (id: string, type: string) => ({
    id, title: 'O' + id, type, required: false, maxCharacters: 0, price: '', values: [],
});

const product: ConfigureProduct = {
    id: '1',
    name: 'Product',
    sku: 'P',
    type: 'bundle',
    sections: [
        {
            kind: 'configurable',
            attributes: [
                { id: '93', label: 'Color', values: [{ id: '49', label: 'Black' }, { id: '50', label: 'Blue' }] },
                { id: '145', label: 'Size', values: [{ id: '166', label: 'XS' }, { id: '167', label: 'S' }] },
            ],
            variants: [],
        },
        {
            kind: 'bundle',
            options: [
                { id: '1', title: 'Ball', input: 'radio', required: true, selections: [selection('11', true), selection('12', false)] },
                { id: '2', title: 'Extras', input: 'checkbox', required: false, selections: [selection('21', false), selection('22', false)] },
            ],
        },
        { kind: 'downloadable', title: 'Links', links: [{ id: '6', title: 'One', price: '' }, { id: '7', title: 'Two', price: '' }] },
        {
            kind: 'custom_options',
            time24h: true,
            options: [option('2', 'field'), option('5', 'drop_down'), option('7', 'checkbox'), option('9', 'file')],
        },
    ],
};

/** The buy request core stored for the line, as the item endpoint hands it back. */
const stored = {
    super_attribute: { '145': '166', '93': '49' },
    bundle_option: { '1': '12', '2': ['22'] },
    bundle_option_qty: { '1': '3' },
    links: ['7'],
    options: { '2': 'Lane1', '5': '1', '7': ['5'], '9': { type: 'image/png', title: 'logo.png' } },
    qty: 1,
};

describe('a cart line opened in the Configure dialog', () => {
    it('opens on the stored choices rather than the product defaults', () => {
        const draft = draftFromBuyRequest(product, stored);

        expect(draft.superAttribute).toEqual({ '93': '49', '145': '166' });
        expect(draft.bundleOption).toEqual({ '1': ['12'], '2': ['22'] });
        expect(draft.bundleQty['1']).toBe(3);
        expect(draft.links).toEqual(['7']);
        expect(draft.options).toMatchObject({ '2': 'Lane1', '5': '1', '7': ['5'] });
        expect(draft.options['9']).toEqual(initialDraft(product).options['9']);
    });

    it('posts an untouched line back as the choices it holds, at the top level where core reads them', () => {
        const fields = buyRequestFieldsUnder(product, draftFromBuyRequest(product, stored), '');

        expect(fields).toMatchObject({
            'super_attribute[93]': '49',
            'super_attribute[145]': '166',
            'bundle_option[1]': '12',
            'bundle_option_qty[1]': '3',
            'bundle_option[2][0]': '22',
            'links[0]': '7',
            'options[2]': 'Lane1',
            'options[5]': '1',
        });
        expect(Object.keys(fields).some((name) => name.startsWith('item['))).toBe(false);
        expect(Object.keys(fields).some((name) => name.startsWith('options[9]'))).toBe(false);
    });

    it('keeps the defaults for a section the stored request says nothing about', () => {
        expect(draftFromBuyRequest(product, { qty: 1 })).toEqual(initialDraft(product));
    });
});

describe('a stored upload on a file option', () => {
    it('is kept, because the dialog cannot upload and core drops a file it is not told to keep', () => {
        expect(keptFileFields(product, stored)).toEqual({ options_9_file_action: 'save_old' });
    });

    it('asks for nothing when the line has no upload', () => {
        expect(keptFileFields(product, { options: { '2': 'Lane1' }, qty: 1 })).toEqual({});
        expect(keptFileFields(product, { qty: 1 })).toEqual({});
    });
});

describe('Enter inside the dialog', () => {
    const press = (target: HTMLElement) => {
        const dialog = createConfigureDialog();
        const confirm = vi.spyOn(dialog, 'confirm').mockImplementation(() => undefined);
        const event = new KeyboardEvent('keydown', { key: 'Enter', cancelable: true });
        Object.defineProperty(event, 'target', { value: target });
        dialog.onEnter(event);

        return { prevented: event.defaultPrevented, confirmed: confirm.mock.calls.length };
    };

    it('confirms the dialog instead of submitting the page form around it', () => {
        expect(press(document.createElement('input'))).toEqual({ prevented: true, confirmed: 1 });
    });

    it('leaves a textarea its new line and a button its own action', () => {
        expect(press(document.createElement('textarea'))).toEqual({ prevented: false, confirmed: 0 });
        expect(press(document.createElement('button'))).toEqual({ prevented: false, confirmed: 0 });
    });
});
