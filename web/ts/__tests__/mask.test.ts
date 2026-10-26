/**
 * A new product's SKU and meta fields follow the name through `catalog/fields_masks/*`, as core's
 * import-handler does (Siteation/Nebula-Admin#424).
 */

import { afterEach, describe, expect, it } from 'vitest';
import Alpine from 'alpinejs';
import { fillMask, followMask, maskPlaceholders, siblingName } from '../fields/mask';

describe('mask', () => {
    it('reads its placeholders', () => {
        expect(maskPlaceholders('{{name}} {{description}}')).toEqual(['name', 'description']);
    });

    it('fills them, drops markup, and is empty while every source is', () => {
        expect(fillMask('{{name}} | Shop', { name: 'Joust' })).toBe('Joust | Shop');
        expect(fillMask('{{name}} {{description}}', { name: 'Joust', description: '<p>Bag <b>x</b></p>{{widget type="a"}}' })).toBe('Joust Bag x');
        expect(fillMask('{{name}} | Shop', { name: '' })).toBe('');
    });

    it('names the source beside the field', () => {
        expect(siblingName('product[meta_title]', 'name')).toBe('product[name]');
        expect(siblingName('sku', 'name')).toBe('name');
    });
});

describe('following a mask, on Alpine\'s own reactivity', () => {
    afterEach(() => {
        delete (window as unknown as { Alpine?: unknown }).Alpine;
    });

    const tick = (): Promise<void> => new Promise((resolve) => { setTimeout(resolve, 0); });

    /** A reactive name model and a reactive field, as the model store and the Alpine component hold them. */
    function setup(fieldName: string, refill: boolean) {
        const models = Alpine.reactive({ 'field:product[name]': { value: 'Jou' } }) as Record<string, { value: unknown }>;
        (window as unknown as { Alpine: unknown }).Alpine = {
            store: () => ({ get: (key: string) => models[key] ?? null }),
            effect: Alpine.effect,
            raw: Alpine.raw,
        };
        const field = Alpine.reactive({ value: '' as unknown, fieldName });
        followMask(field, '{{name}} | Shop', refill);
        const name = models['field:product[name]'] as { value: unknown };

        return { field, name };
    }

    it('follows the name until the admin types their own value, and again after they clear it and the name changes', async () => {
        const { field, name } = setup('product[meta_title]', false);
        expect(field.value).toBe('Jou | Shop');

        name.value = 'Joust';
        await tick();
        expect(field.value).toBe('Joust | Shop');

        field.value = 'My own title';
        name.value = 'Joust Duffle';
        await tick();
        expect(field.value).toBe('My own title');

        field.value = '';
        await tick();
        expect(field.value).toBe('');

        name.value = 'Joust Duffle Bag';
        await tick();
        expect(field.value).toBe('Joust Duffle Bag | Shop');
    });

    it('refills at once when cleared, as core\'s SKU does (autoImportIfEmpty)', async () => {
        const { field, name } = setup('product[sku]', true);
        field.value = 'MY-SKU';
        name.value = 'Joust';
        await tick();
        expect(field.value).toBe('MY-SKU');

        field.value = '';
        await tick();
        expect(field.value).toBe('Joust | Shop');
    });

    it('fills from nothing while the source field has not registered yet', () => {
        (window as unknown as { Alpine: unknown }).Alpine = { store: () => ({ get: () => null }), effect: Alpine.effect, raw: Alpine.raw };
        const field = Alpine.reactive({ value: '' as unknown, fieldName: 'product[sku]' });

        followMask(field, '{{name}}');
        expect(field.value).toBe('');
    });
});
