/**
 * A configurable's own Price follows its variations as core's `price-configurable` component does
 * (Siteation/Nebula-Admin#421): disabled, emptied and posted empty while it has variations, an ordinary
 * price without any.
 */

import Alpine from 'alpinejs';
import { afterEach, describe, expect, it } from 'vitest';
import { createConfigurableEditor, followPrice } from '../components/catalog/configurable-editor';

const tick = (): Promise<void> => new Promise((resolve) => { setTimeout(resolve, 0); });

interface Price { value: unknown; disabled: boolean; postsWhileDisabled: boolean }

function setup(rows: unknown[], price: Price) {
    const models = Alpine.reactive({ 'field:product[price]': price }) as Record<string, Price>;
    (window as unknown as { Alpine: unknown }).Alpine = {
        store: () => ({ get: (key: string) => models[key] ?? null }),
        effect: Alpine.effect,
        raw: Alpine.raw,
    };
    const editor = Alpine.reactive({ rows, clearedPrice: '' });
    followPrice(editor);

    return { editor, price: models['field:product[price]'] as Price };
}

describe('the price of a configurable product', () => {
    afterEach(() => {
        delete (window as unknown as { Alpine?: unknown }).Alpine;
    });

    it('is disabled, emptied and still posted while the product has variations', () => {
        const { price } = setup([{ id: 1 }], { value: '32.50', disabled: false, postsWhileDisabled: false });

        expect(price).toMatchObject({ value: '', disabled: true, postsWhileDisabled: true });
    });

    it('is an ordinary price without variations', () => {
        const { price } = setup([], { value: '19', disabled: false, postsWhileDisabled: false });

        expect(price).toMatchObject({ value: '19', disabled: false, postsWhileDisabled: false });
    });

    it('follows the first variation added and the last one removed without a save', async () => {
        const { editor, price } = setup([], { value: '19', disabled: false, postsWhileDisabled: false });

        editor.rows.push({ id: 7 });
        await tick();
        expect(price).toMatchObject({ value: '', disabled: true });

        editor.rows.splice(0);
        await tick();
        expect(price).toMatchObject({ disabled: false, postsWhileDisabled: false });
    });

    it('keeps a store view "Use Default Value" posting once the last variation goes', async () => {
        const { editor, price } = setup([{ id: 1 }], { value: '', disabled: false, postsWhileDisabled: true });

        editor.rows.splice(0);
        await tick();
        expect(price.postsWhileDisabled).toBe(true);
    });

    it('keeps the price it empties', () => {
        const { editor } = setup([{ id: 1 }], { value: '32.50', disabled: false, postsWhileDisabled: false });

        expect(editor.clearedPrice).toBe('32.50');
    });

    /**
     * Rows are seeded from the product's Price. Once the first variations emptied it, the live value was '' and
     * `??` kept it, so every variation added later started at '' and blocked the save on "Price must be zero or more".
     */
    it('seeds a variation added after the price was emptied from the price it held', async () => {
        const price = { value: '19', disabled: false, postsWhileDisabled: false };
        const models = Alpine.reactive({ 'field:product[price]': price }) as Record<string, Price>;
        (window as unknown as { Alpine: unknown }).Alpine = {
            store: () => ({ get: (key: string) => models[key] ?? null }),
            effect: Alpine.effect,
            raw: Alpine.raw,
        };
        const editor = Alpine.reactive(createConfigurableEditor({
            attributes: [], selected: [], children: [], attributeSetId: 4, parentSku: 'CFG', parentName: 'Tee', parentPrice: '', parentWeight: '1',
        }));
        followPrice(editor);

        editor.rows.push(editor.newRow({ 93: '49' }));
        await tick();
        expect(models['field:product[price]']?.value).toBe('');

        expect(editor.newRow({ 93: '52' }).price).toBe('19');
    });
});
