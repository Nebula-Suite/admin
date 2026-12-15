import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'child_process';
import * as path from 'path';
import { adminUrl } from '../support/env';

/**
 * The product gallery at "All Store Views" (#472).
 *
 * Store 0 is where default alt text is written, so it has no "Use Default Value" checkbox and nothing
 * may lock its fields. The lock was bound as `img.use_default?.label`, which is `undefined` at store 0,
 * and Alpine's x-bind turns an `undefined` result of a dotted expression into `''`: a present boolean
 * attribute. Every alt text input rendered readonly and every visibility switch disabled.
 *
 * Since #475 every image carries `use_default` as an object at every scope, with `inheritable` false at
 * store 0, so the checkbox and the posted flags are shown by that value rather than by the object.
 *
 * Needs a product with at least one gallery image. NEBULA_GALLERY_PRODUCT_ID names one; without it
 * `fixtures/gallery-product.php` finds or creates its own. When neither yields a product the spec
 * fails rather than skips, because a skip reports green with nothing checked.
 */
const FIXTURE = path.resolve(__dirname, '../fixtures/gallery-product.php');

let productId: string | undefined;

/**
 * The id of a product with gallery images, from the environment or from the fixture.
 *
 * @returns {string}
 */
function galleryProductId(): string {
    if (productId) {
        return productId;
    }

    if (process.env.NEBULA_GALLERY_PRODUCT_ID) {
        productId = process.env.NEBULA_GALLERY_PRODUCT_ID;
        return productId;
    }

    let out: string;
    try {
        out = execFileSync('php', [FIXTURE], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });
    } catch (error) {
        const stderr = (error as { stderr?: string }).stderr ?? '';
        const stdout = (error as { stdout?: string }).stdout ?? '';
        throw new Error(`fixtures/gallery-product.php could not provide a product with images.\n${stdout}${stderr}`);
    }

    const fixture = JSON.parse(out.trim().split('\n').pop() ?? '') as { id: number; images: number };
    productId = String(fixture.id);

    return productId;
}

/**
 * Opens the product form at a scope and brings the gallery into view. With tabbed edit layouts on
 * (the CI shop turns them on) the gallery sits in the Content tab and is hidden until it is selected.
 *
 * @param {Page} page
 * @param {number} store
 * @returns {Promise<void>}
 */
async function openGallery(page: Page, store: number) {
    await page.goto(adminUrl(`catalog/product/edit/id/${galleryProductId()}/store/${store}`), { waitUntil: 'networkidle' });
    const contentTab = page.getByRole('navigation', { name: 'Section Tabs' }).getByRole('button', { name: 'Content' });
    if (await contentTab.count() > 0) {
        await contentTab.click();
    }
    await page.evaluate(() => document.querySelectorAll('details').forEach((d) => d.setAttribute('open', '')));
}

test.describe('product gallery at All Store Views', () => {
    test('alt text and visibility can be edited', async ({ page }) => {
        await openGallery(page, 0);

        const altTexts = page.locator('input[name^="product[media_gallery][images]"][name$="[label]"]');
        await expect(altTexts, 'the product has no gallery image to check').not.toHaveCount(0);

        for (const input of await altTexts.all()) {
            await expect(input).not.toHaveAttribute('readonly');
        }

        const gallery = page.locator('[x-data^="nebulaMediaGallery"]');
        const switches = gallery.locator('button.nebula-switch[role="switch"]');
        await expect(switches).not.toHaveCount(0);
        for (const toggle of await switches.all()) {
            await expect(toggle).toBeEnabled();
        }

        await expect(gallery.locator('input[type="checkbox"][x-model^="img.use_default."]')).toHaveCount(0);
        await expect(gallery.locator('input[name$="[label_use_default]"]')).toHaveCount(0);

        const marker = `alt-${Date.now()}`;
        await altTexts.first().fill(marker);
        await expect(altTexts.first()).toHaveValue(marker);
    });
});

test.describe('product gallery at a store view', () => {
    test('Use Default Value locks exactly the inherited fields', async ({ page }) => {
        await openGallery(page, 1);

        const rows = page.locator('[x-data^="nebulaMediaGallery"] .nebula-media-row');
        await expect(rows, 'the product has no gallery image to check').not.toHaveCount(0);

        for (const row of await rows.all()) {
            const labelDefault = row.locator('input[type="checkbox"][x-model="img.use_default.label"]');
            const disabledDefault = row.locator('input[type="checkbox"][x-model="img.use_default.disabled"]');
            const altText = row.locator('input[name$="[label]"]');
            const toggle = row.locator('button.nebula-switch[role="switch"]');
            await expect(labelDefault).toHaveCount(1);
            await expect(disabledDefault).toHaveCount(1);
            await expect(row.locator('input[name$="[label_use_default]"]')).toHaveCount(1);

            await labelDefault.check();
            await expect(altText).toHaveAttribute('readonly');
            await labelDefault.uncheck();
            await expect(altText).not.toHaveAttribute('readonly');
            await expect(row.locator('input[name$="[label_use_default]"]')).toHaveValue('0');

            await disabledDefault.check();
            await expect(toggle).toBeDisabled();
            await disabledDefault.uncheck();
            await expect(toggle).toBeEnabled();
            await expect(row.locator('input[name$="[disabled_use_default]"]')).toHaveValue('0');
        }
    });
});
