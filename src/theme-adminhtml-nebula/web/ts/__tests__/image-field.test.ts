/**
 * The image field must keep a stored image on save. Magento's category Save fills every
 * image attribute missing from the post with an empty string, which stores NULL, so an
 * untouched field posts the stored image in the stock `field[0][name|url]` shape.
 */

import { beforeAll, describe, expect, it } from 'vitest';
import { registerImageField } from '../fields/image';

interface ImageField {
    removeImage(): void;
    serialize(): { name: string; value: unknown }[];
    currentAsset(): { url: string } | null;
    uploaded: unknown;
}

type Factory = (config: Record<string, unknown>) => ImageField;

let factory: Factory;

beforeAll(() => {
    (window as unknown as { Alpine: unknown }).Alpine = {
        data: (_name: string, fn: Factory) => {
            factory = fn;
        },
    };
    registerImageField();
    document.dispatchEvent(new Event('alpine:init'));
});

const stored = {
    fieldName: 'image',
    value: '/media/catalog/category/hero.jpg',
    name: 'hero.jpg',
};

describe('image field serialize', () => {
    it('posts the stored image when nothing changed', () => {
        expect(factory(stored).serialize()).toEqual([
            { name: 'image[0][name]', value: 'hero.jpg' },
            { name: 'image[0][url]', value: '/media/catalog/category/hero.jpg' },
        ]);
    });

    it('derives the name from a stored value that arrives as a plain string', () => {
        expect(factory({ fieldName: 'image', value: 'beauty-41.webp' }).serialize()).toEqual([
            { name: 'image[0][name]', value: 'beauty-41.webp' },
            { name: 'image[0][url]', value: 'beauty-41.webp' },
        ]);
    });

    it('derives the name when the renderer sends an empty one', () => {
        expect(factory({ fieldName: 'image', value: 'beauty-41.webp', name: '' }).serialize()[0]).toEqual({
            name: 'image[0][name]',
            value: 'beauty-41.webp',
        });
    });

    it('takes the file name from the end of a stored path', () => {
        expect(factory({ fieldName: 'image', value: '/media/catalog/category/hero.jpg?v=2' }).serialize()[0]).toEqual({
            name: 'image[0][name]',
            value: 'hero.jpg',
        });
    });

    it('posts nothing when there is no stored image', () => {
        expect(factory({ fieldName: 'image', value: '' }).serialize()).toEqual([]);
    });

    it('posts the delete marker after removal', () => {
        const field = factory(stored);
        field.removeImage();
        expect(field.serialize()).toEqual([{ name: 'image[0][delete]', value: '1' }]);
    });

    it('still posts the stored image when disabled', () => {
        expect(factory({ ...stored, disabled: true }).serialize()).toEqual([
            { name: 'image[0][name]', value: 'hero.jpg' },
            { name: 'image[0][url]', value: '/media/catalog/category/hero.jpg' },
        ]);
    });
});

describe('image field currentAsset', () => {
    it('offers the stored image to the focal slots', () => {
        expect(factory(stored).currentAsset()).toEqual({ url: '/media/catalog/category/hero.jpg' });
    });

    it('offers nothing without a stored image, while disabled, removed or with an upload pending', () => {
        expect(factory({ fieldName: 'image', value: '' }).currentAsset()).toBeNull();
        expect(factory({ ...stored, disabled: true }).currentAsset()).toBeNull();

        const removed = factory(stored);
        removed.removeImage();
        expect(removed.currentAsset()).toBeNull();

        const pending = factory(stored);
        pending.uploaded = { name: 'new.jpg', file: 'n/e/new.jpg' };
        expect(pending.currentAsset()).toBeNull();
    });
});
