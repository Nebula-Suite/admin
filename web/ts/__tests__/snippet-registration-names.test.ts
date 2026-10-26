/**
 * Each snippet template names its Alpine component in `x-data`, and the bundle must register that exact name.
 * A rename on one side renders the markup with no component behind it, and nothing errors
 * (Siteation/Nebula-Admin#428). The PHP side, `SnippetAlpineSingleRegistrationTest`, pins the template names.
 */

import { afterEach, describe, expect, it } from 'vitest';
import { registerAttributeOptions } from '../components/catalog/attribute-options';
import { registerMediaGallery } from '../components/catalog/media-gallery';
import { registerStockFields } from '../components/catalog/stock-fields';
import { registerTierPrices } from '../components/catalog/tier-prices';

function registeredBy(register: () => void): string[] {
    const names: string[] = [];
    (window as unknown as { Alpine: unknown }).Alpine = { data: (name: string) => { names.push(name); } };
    register();
    document.dispatchEvent(new Event('alpine:init'));

    return names;
}

describe('snippet component names', () => {
    afterEach(() => {
        delete (window as unknown as { Alpine?: unknown }).Alpine;
    });

    it.each([
        ['nebulaMediaGallery', registerMediaGallery],
        ['nebulaStockFields', registerStockFields],
        ['nebulaTierPrices', registerTierPrices],
        ['nebulaAttributeOptions', registerAttributeOptions],
    ])('registers %s', (name, register) => {
        expect(registeredBy(register)).toContain(name);
    });
});
