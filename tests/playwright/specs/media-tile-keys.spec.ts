import { test, expect, Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Keys pressed on a tile's own buttons must not reach the tile's "open details" handler.
 *
 * Requires the seeded images in `pub/media/wysiwyg` (fixtures/seed.php). Nothing is deleted.
 */
async function openMedia(page: Page) {
    await page.goto(adminUrl('nebulamedia/gallery'), { waitUntil: 'domcontentloaded' });
    const media = page.locator('.nebula-media-gallery .nebula-media-manager');
    const tile = media.locator('.nebula-media-tile').first();
    await expect(tile).toBeVisible({ timeout: 30_000 });

    return {
        tile,
        detail: media.locator('.nebula-media-detail'),
        check: tile.getByRole('button', { name: 'Select image', exact: true }),
        remove: tile.getByRole('button', { name: 'Delete image', exact: true }),
        // The standalone page renders the dialog beside the manager, not inside it.
        cancel: page.locator('.nebula-media-gallery').getByRole('button', { name: 'Cancel', exact: true }),
    };
}

for (const key of ['Enter', 'Space']) {
    test(`${key} on the select button selects without opening details`, async ({ page }) => {
        const { check, detail } = await openMedia(page);

        await check.focus();
        await page.keyboard.press(key);

        await expect(check).toHaveAttribute('aria-pressed', 'true');
        await expect(check).toBeFocused();
        await expect(detail).toBeHidden();
    });

    test(`${key} on the delete button asks to delete and returns focus on cancel`, async ({ page }) => {
        const { remove, cancel, detail } = await openMedia(page);

        await remove.focus();
        await page.keyboard.press(key);

        await expect(cancel).toBeFocused();
        await expect(detail).toBeHidden();

        await page.keyboard.press(key);

        await expect(cancel).toBeHidden();
        await expect(remove).toBeFocused();
    });

    test(`${key} on the tile opens details`, async ({ page }) => {
        const { tile, detail } = await openMedia(page);

        await tile.focus();
        await page.keyboard.press(key);

        await expect(detail).toBeVisible();
    });
}
