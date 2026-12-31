import { test, expect, Page } from '@playwright/test';
import { adminUrl } from '../support/env';

// A test that ends while the listing is still being fetched must not fail on that request.
test.afterEach(async ({ page }) => {
    await page.unrouteAll({ behavior: 'ignoreErrors' });
});

/**
 * Opens the Media page with its three seeded files (fixtures/seed.php).
 *
 * Delete and move are faked: the server never changes a file, and the listing leaves those files
 * out from then on.
 *
 * @param page
 * @returns The names of the listed files and a locator for a file's tile.
 */
async function openMedia(page: Page) {
    const deleted: string[] = [];

    await page.route(/nebulamedia\/browser\/deleteFile/, async (route) => {
        deleted.push(route.request().postData()?.match(/name="file"\r\n\r\n(.*)\r\n/)?.[1] ?? '');
        await route.fulfill({ json: { success: true, data: { contents: {} } } });
    });
    let tree: unknown;
    let contents: { files: { id: string }[] };

    await page.route(/nebulamedia\/browser\/tree/, async (route) => {
        const response = await route.fetch();
        tree = (await response.json()).data.tree;
        await route.fulfill({ response });
    });
    await page.route(/nebulamedia\/browser\/move/, async (route) => {
        for (const [, id] of route.request().postData()?.matchAll(/name="files\[\]"\r\n\r\n(.*)\r\n/g) ?? []) {
            deleted.push(id);
        }
        const files = contents.files.filter((file) => !deleted.includes(file.id));
        await route.fulfill({ json: { success: true, data: { moved: 1, tree, contents: { ...contents, files } } } });
    });
    await page.route(/nebulamedia\/browser\/contents/, async (route) => {
        const response = await route.fetch();
        const body = await response.json();
        contents = body.data;
        body.data.files = body.data.files.filter((file: { id: string }) => !deleted.includes(file.id));
        await route.fulfill({ response, json: body });
    });
    await page.goto(adminUrl('nebulamedia/gallery'), { waitUntil: 'domcontentloaded' });

    const tiles = page.locator('[data-file-id]');
    await expect(tiles.first()).toBeVisible({ timeout: 30_000 });
    const ids = await tiles.evaluateAll((all) => all.map((tile) => tile.getAttribute('data-file-id') ?? ''));
    expect(ids.length, 'the folder needs at least three images').toBeGreaterThanOrEqual(3);

    return { ids, tile: (id: string) => page.locator(`[data-file-id="${id}"]`) };
}

/**
 * @param page
 */
async function confirmDelete(page: Page): Promise<void> {
    const cancel = page.getByRole('button', { name: 'Cancel', exact: true });
    await expect(cancel).toBeFocused();
    await page.keyboard.press('Tab');
    await page.keyboard.press('Enter');
    await expect(cancel).toBeHidden();
}

test('a confirmed delete moves focus to the file that took its place', async ({ page }) => {
    const { ids, tile } = await openMedia(page);

    await tile(ids[0]).getByRole('button', { name: 'Delete image', exact: true }).focus();
    await page.keyboard.press('Enter');
    await confirmDelete(page);

    await expect(tile(ids[0])).toHaveCount(0);
    await expect(tile(ids[1])).toBeFocused();
});

test('deleting the last file in the list moves focus to the one before it', async ({ page }) => {
    const { ids, tile } = await openMedia(page);

    await tile(ids[ids.length - 1]).press('Enter');
    await page.getByRole('button', { name: 'Delete', exact: true }).focus();
    await page.keyboard.press('Enter');
    await confirmDelete(page);

    await expect(tile(ids[ids.length - 2])).toBeFocused();
});

test('deleting every listed file moves focus to the empty list', async ({ page }) => {
    const { ids, tile } = await openMedia(page);

    for (const id of ids) {
        await tile(id).getByRole('button', { name: 'Select image', exact: true }).press('Enter');
    }
    await page.getByRole('button', { name: 'Delete selected' }).press('Enter');
    await confirmDelete(page);

    await expect.poll(() => page.evaluate(() => document.activeElement?.textContent ?? '')).toContain('No images in this folder');
    expect(await page.evaluate(() => document.activeElement === document.body)).toBe(false);
});

test('closing the preview returns focus to the file', async ({ page }) => {
    const { ids, tile } = await openMedia(page);

    await tile(ids[1]).press('Enter');
    await page.getByRole('button', { name: 'Close preview' }).press('Enter');

    await expect(tile(ids[1])).toBeFocused();
});

test('moving files moves focus to the file that took their place', async ({ page }) => {
    const { ids, tile } = await openMedia(page);

    await tile(ids[0]).getByRole('button', { name: 'Select image', exact: true }).press('Enter');
    const target = page.getByRole('combobox', { name: 'Move to' });
    await target.focus();
    const used = target.locator('option:enabled', { hasText: 'nebula-used' });
    await target.selectOption(await used.getAttribute('value'));

    await expect(tile(ids[0])).toHaveCount(0);
    await expect(tile(ids[1])).toBeFocused();
});

test('the delete confirmation is a named dialog', async ({ page }) => {
    const { ids, tile } = await openMedia(page);

    await tile(ids[0]).getByRole('button', { name: 'Delete image', exact: true }).press('Enter');
    const dialog = page.getByRole('alertdialog', { name: 'Delete image', exact: true });

    await expect(dialog).toBeVisible();
    await expect(dialog).toHaveAccessibleDescription(/cannot be undone/);
});
