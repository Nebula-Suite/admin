/**
 * The gallery's roles at a store view post what core's form posts (Siteation/Nebula-Admin#411).
 *
 * A role with no image posts nothing from its radios, so its `use_default[<role>]` flag reached the controller
 * alone: `AttributeFilter` ignores a flag for an attribute missing from the POST, and an untouched save wrote
 * `swatch_image = no_selection` at the store view. Core posts `product[swatch_image]=no_selection`. The flags
 * ride on a models entry beside those values, not on hidden inputs.
 */

import { describe, expect, it } from 'vitest';
import { createMediaGallery, serializeRoles } from '../components/catalog/media-gallery';

function storeView(roleUseDefault: Record<string, boolean> | null) {
    return createMediaGallery({
        images: [],
        baseImage: '/m/a.jpg',
        smallImage: '/m/a.jpg',
        thumbnailImage: '/m/a.jpg',
        swatchImage: 'no_selection',
        roleUseDefault,
    });
}

describe('gallery roles at a store view', () => {
    it('posts an unassigned flagged role as no_selection, beside its flag', () => {
        const pairs = serializeRoles(storeView({ image: true, small_image: true, thumbnail: true, swatch_image: true }));

        expect(pairs).toContainEqual({ name: 'product[swatch_image]', value: 'no_selection' });
        expect(pairs).toContainEqual({ name: 'use_default[swatch_image]', value: '1' });
    });

    it('leaves an assigned role to its radio', () => {
        const names = serializeRoles(storeView({ image: true, small_image: true, thumbnail: true, swatch_image: true }))
            .map((pair) => pair.name);

        expect(names).not.toContain('product[image]');
        expect(names).toContain('use_default[image]');
    });

    it('posts a value only for a role that carries the flag', () => {
        const pairs = serializeRoles(storeView({ image: true }));

        expect(pairs.map((pair) => pair.name)).toEqual(['use_default[image]']);
    });

    it('posts nothing at the default scope', () => {
        expect(serializeRoles(storeView(null))).toEqual([]);
    });

    it('carries a role the merchant made the store view\'s own as 0', () => {
        const gallery = storeView({ image: true, small_image: true, thumbnail: true, swatch_image: true });
        gallery.pickRole('small_image', '/m/b.jpg');

        expect(serializeRoles(gallery)).toContainEqual({ name: 'use_default[small_image]', value: '0' });
    });
});
