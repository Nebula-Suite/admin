import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';
import { NebulaGridPage } from '../pages/NebulaGridPage';

/**
 * The picker modal, and specifically the Escape flow, which had zero coverage and is the thing
 * most likely to break silently.
 *
 * The picker is a `<dialog>` opened with `showModal()`, and the delete confirmation inside it is
 * an absolutely-positioned panel rather than a second dialog. That is deliberate and it is easy to
 * "tidy up" into `window.Nebula.confirm`, which mounts a root-level `<dialog>` and calls
 * `showModal()` on it. Stacking dialogs breaks Escape: the top-level one takes the key, so one
 * press closes the confirm AND the picker, and the merchant loses the browsing they had done.
 *
 * There is no assertion that reads "do not use Nebula.confirm here". This is that assertion.
 *
 * The picker is reached through a WYSIWYG surface rather than the media page, because that is the
 * flow it exists for and the only one where losing the dialog costs the user anything.
 */

const EDITOR_ROUTE = 'cms/page/new';

// A test can end while a routed listing request is still in flight, which would fail it.
test.afterEach(async ({ page }) => {
    await page.unrouteAll({ behavior: 'ignoreErrors' });
});

/**
 * The PICKER's dialog, not whichever `<dialog.nebula-modal>` happens to be first in the document.
 *
 * A Nebula admin page carries about seven of them (the command palette, the image editor, confirm,
 * a couple of sheets), all closed, all sharing `.nebula-modal`. An unqualified selector matches the
 * palette and reports the picker as never opening. The picker is the one inside
 * `.nebula-media-picker`.
 */
function picker(page: import('@playwright/test').Page) {
    return page.locator('.nebula-media-picker > dialog.nebula-modal');
}

/**
 * The modal must be complete on a host that declares ONLY the block.
 *
 * This is the regression that took image upload out of the CMS editor. `scripts.phtml` used to
 * pull the browser in with a raw `include`, so a host had to declare one block and nothing else.
 * Making the browser a real block, so contributions have somewhere to land, quietly turned that
 * into a dependency on two aliased children — and the children were added to the two layout files
 * in the free package and nowhere else. `module-nebula-cms` declares its own instance for the CMS
 * editor, which runs on `admin-empty` and therefore has no `before.body.end` for the free
 * package's `default.xml` to reach. That instance had no children, so the modal rendered its head
 * and footer around nothing, with no error in any log and every gate green.
 *
 * The editor route is used deliberately rather than a page the free package controls: the point
 * is to cover a host in ANOTHER package that declares the block its own way.
 */
test.describe('the picker modal on a host that declares only the block', () => {
    /**
     * Opens the Nebula CMS editor on the first page the CMS grid lists, and skips when the shop
     * has no such editor (it ships with Pro).
     *
     * @param page
     */
    async function openEditor(page: import('@playwright/test').Page): Promise<void> {
        await new NebulaGridPage(page).goto('cms/page/');
        const href = await page.locator('a[href*="cms/page/edit/page_id/"]').first().getAttribute('href');
        const id = href?.match(/page_id\/(\d+)/)?.[1];
        expect(id, 'the CMS pages grid lists a page to open in the editor').toBeTruthy();

        const response = await page.goto(
            adminUrl(`nebula_cms/editor/index/type/cms_page/id/${id}`),
            { waitUntil: 'domcontentloaded' },
        );
        test.skip(response?.status() === 404, 'the Nebula CMS editor is a Pro module and this shop does not have it');
    }

    test('has a browser body, not just a head and a footer', async ({ page }) => {
        await openEditor(page);

        const modal = page.locator('.nebula-media-picker > dialog.nebula-modal');
        await expect(modal).toHaveCount(1);

        // The specific failure: the frame renders, and it is empty.
        await expect(
            modal.locator('.nebula-media-manager'),
            'the picker modal has no browser body on this host',
        ).toHaveCount(1);
    });

    test('opens, lists files and resolves an insert', async ({ page }) => {
        await openEditor(page);

        await page.evaluate(() => {
            const w = window as unknown as { __picked?: { src: string } | null };
            w.__picked = undefined;
            void window.NebulaMedia?.open().then((result) => {
                w.__picked = result;
            });
        });

        const modal = page.locator('.nebula-media-picker > dialog.nebula-modal');
        await expect(modal).toBeVisible();
        await modal.locator('.nebula-media-tile').first().click();
        await modal.locator('button', { hasText: 'Insert image' }).click();

        await expect
            .poll(
                async () => page.evaluate(
                    () => (window as unknown as { __picked?: { src: string } | null }).__picked?.src,
                ),
                { message: 'the editor could not insert an image' },
            )
            .toBeTruthy();
    });
});

test.describe('the picker modal', () => {
    test('opens over an editor and closes on Escape', async ({ page }) => {
        await page.goto(adminUrl(EDITOR_ROUTE), { waitUntil: 'domcontentloaded' });

        const opened = await page.evaluate(async () => {
            if (!window.NebulaMedia) {
                return false;
            }
            void window.NebulaMedia.open();
            return true;
        });
        expect(opened, 'window.NebulaMedia was never claimed, so no editor can open the picker').toBe(true);

        const dialog = picker(page);
        await expect(dialog).toBeVisible();

        await page.keyboard.press('Escape');
        await expect(dialog).toBeHidden();
    });

    /**
     * The specific regression: Escape with the delete confirmation open must close the
     * confirmation and leave the picker open. Two presses, two closes, in that order.
     */
    test('Escape closes the delete confirmation first, and the picker second', async ({ page }) => {
        await page.goto(adminUrl(EDITOR_ROUTE), { waitUntil: 'domcontentloaded' });
        await page.evaluate(() => {
            void window.NebulaMedia?.open();
        });

        const dialog = picker(page);
        await expect(dialog).toBeVisible();
        await expect(dialog.locator('.nebula-media-tile').first()).toBeVisible();

        await dialog.locator('.nebula-media-tile').first().hover();
        await dialog.locator('.nebula-media-tile__delete').first().click();

        const confirm = dialog.locator('.nebula-modal__title', { hasText: 'Delete image' });
        await expect(confirm).toBeVisible();

        await page.keyboard.press('Escape');
        await expect(confirm, 'the first Escape did not close the confirmation').toBeHidden();
        await expect(dialog, 'the first Escape closed the picker as well').toBeVisible();

        await page.keyboard.press('Escape');
        await expect(dialog).toBeHidden();
    });

    /**
     * The insert flow end to end, including the part the merge could break silently: reopening the
     * picker on a selection it already has. The rehydrated file is not in the current folder
     * listing by definition, and the "clear the selection when the folder no longer contains it"
     * rule used to throw it away.
     */
    test('inserts a selection and restores it on reopen', async ({ page }) => {
        await page.goto(adminUrl(EDITOR_ROUTE), { waitUntil: 'domcontentloaded' });

        /*
         * Stash the RESOLVED value on the page, never the pending promise.
         *
         * `page.evaluate(() => somePendingPromise)` asks Playwright to serialize a promise across
         * the boundary and await it there, which is fragile and, when the resolution depends on a
         * later step in the same test, deadlock-shaped. Resolving into a plain variable in page
         * context and polling for it is the same assertion without the trap.
         */
        await page.evaluate(() => {
            const w = window as unknown as { __picked?: { src: string } | null };
            w.__picked = undefined;
            void window.NebulaMedia?.open().then((result) => {
                w.__picked = result;
            });
        });

        const dialog = picker(page);
        await expect(dialog).toBeVisible();
        await dialog.locator('.nebula-media-tile').first().click();
        await dialog.locator('button', { hasText: 'Insert image' }).click();

        await expect(dialog).toBeHidden();

        await expect
            .poll(
                async () => page.evaluate(
                    () => (window as unknown as { __picked?: { src: string } | null }).__picked?.src,
                ),
                { message: 'the picker never resolved with a selection' },
            )
            .toBeTruthy();

        const src = await page.evaluate(
            () => (window as unknown as { __picked: { src: string } }).__picked.src,
        );

        // Reopen on that selection with a distinctive alt, and require it to come back.
        await page.evaluate((chosen) => {
            void window.NebulaMedia?.open({
                selection: { src: chosen, alt: 'Restored alt', width: null, height: null, alignment: 'left' },
            });
        }, src);

        await expect(dialog).toBeVisible();
        await expect(
            dialog.locator('#nebula-media-browser-alt'),
            'the rehydrated selection was discarded when the folder loaded',
        ).toHaveValue('Restored alt');
    });
});

/**
 * The refusal is faked at the delete request, so no file in the shop is touched.
 */
test.describe('a refused delete in the picker', () => {
    test.use({ viewport: { width: 1280, height: 420 } });

    test('keeps the reason in view, announces it and returns focus to the file', async ({ page }) => {
        const reason = 'Cannot delete: still used in CMS content.';
        await page.route(/nebulamedia\/browser\/deleteFile/, (route) => route.fulfill({
            json: { success: false, message: reason },
        }));
        await page.goto(adminUrl(EDITOR_ROUTE), { waitUntil: 'domcontentloaded' });
        await page.evaluate(() => {
            void window.NebulaMedia?.open();
        });

        const dialog = picker(page);
        const tile = dialog.locator('.nebula-media-tile').last();
        await expect(tile).toBeVisible();

        const grid = dialog.locator('.nebula-media-grid-wrap');
        await grid.evaluate((element) => element.scrollTo(0, element.scrollHeight));
        expect(await grid.evaluate((element) => element.scrollTop), 'the grid did not scroll').toBeGreaterThan(0);

        await tile.hover();
        await tile.locator('.nebula-media-tile__delete').click();
        await dialog.getByRole('button', { name: 'Delete', exact: true }).click();

        const alert = dialog.getByRole('alert');
        await expect(alert).toHaveText(reason);
        await expect(alert).toBeInViewport();
        await expect(tile).toBeFocused();
    });
});


/**
 * In a narrow window the details stand in place of the file list, so the refused file's tile
 * cannot take focus and the message is above the button that asked.
 */
for (const host of ['media page', 'picker'] as const) {
    test.describe(`a refused delete from the details in a narrow ${host}`, () => {
        test.use({ viewport: { width: 390, height: 640 } });

        test('brings the reason into view and focuses it', async ({ page }) => {
            const reason = 'Cannot delete: still used in CMS content.';
            await page.route(/nebulamedia\/browser\/deleteFile/, (route) => route.fulfill({
                json: { success: false, message: reason },
            }));
            await page.goto(adminUrl(host === 'picker' ? EDITOR_ROUTE : 'nebulamedia/gallery'), {
                waitUntil: 'domcontentloaded',
            });
            if (host === 'picker') {
                await page.evaluate(() => {
                    void window.NebulaMedia?.open();
                });
            }

            const frame = host === 'picker' ? picker(page) : page.locator('.nebula-media-gallery');
            await frame.locator('.nebula-media-tile').first().click();
            await frame.locator('.nebula-media-detail').getByRole('button', { name: 'Delete', exact: true }).click();
            await frame.locator('.nebula-scrim + div').getByRole('button', { name: 'Delete', exact: true }).click();

            const alert = frame.locator('.nebula-media-library [role="alert"]');
            await expect(alert).toHaveText(reason);
            await expect(alert).toBeFocused();
            // A sticky bar can cover a message that counts as inside the viewport.
            await expect.poll(() => alert.evaluate((element) => {
                const box = element.getBoundingClientRect();

                return element.contains(document.elementFromPoint(box.x + 8, box.y + box.height / 2));
            })).toBe(true);
        });
    });
}

test('Escape closes the delete confirmation on the media page', async ({ page }) => {
    await page.goto(adminUrl('nebulamedia/gallery'), { waitUntil: 'domcontentloaded' });
    const frame = page.locator('.nebula-media-gallery');
    await frame.locator('.nebula-media-tile').first().hover();
    await frame.locator('.nebula-media-tile__delete').first().click();

    const confirm = frame.locator('.nebula-scrim + div');
    await expect(confirm).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(confirm).toBeHidden();
});

/**
 * On a phone the Media page is as tall as its files, so whatever centres on the whole panel or
 * sits at its top can be far from the window. Nothing here may click before measuring what it
 * opened: Playwright would scroll it into view and hide exactly that.
 */
for (const size of [{ width: 320, height: 640 }, { width: 390, height: 844 }]) {
    for (const host of ['media page', 'picker'] as const) {
        test.describe(`deleting from a lower tile, ${host} at ${size.width}px`, () => {
            test.use({ viewport: size, hasTouch: true });

            test('asks and answers inside the window', async ({ page }) => {
                const reason = 'Cannot delete: still used in CMS content.';
                await page.route(/nebulamedia\/browser\/contents/, async (route) => {
                    const response = await route.fetch();
                    const body = await response.json();
                    const file = body.data.files[0];
                    if (file) {
                        body.data.files = Array.from({ length: 16 }, (_, index) => ({ ...file, id: `${file.id}-${index}` }));
                    }
                    await route.fulfill({ response, json: body });
                });
                await page.route(/nebulamedia\/browser\/deleteFile/, (route) => route.fulfill({
                    json: { success: false, message: reason },
                }));
                await page.goto(adminUrl(host === 'picker' ? EDITOR_ROUTE : 'nebulamedia/gallery'), {
                    waitUntil: 'domcontentloaded',
                });
                if (host === 'picker') {
                    await page.evaluate(() => {
                        void window.NebulaMedia?.open();
                    });
                }

                const frame = host === 'picker' ? picker(page) : page.locator('.nebula-media-gallery');
                await frame.locator('.nebula-media-tile__delete').last().tap();

                const confirm = frame.locator('.nebula-scrim + div');
                await expect(confirm).toBeVisible();
                const box = (await confirm.boundingBox())!;
                expect(box.y).toBeGreaterThanOrEqual(0);
                expect(box.y + box.height).toBeLessThanOrEqual(size.height);

                await confirm.getByRole('button', { name: 'Delete', exact: true }).click();

                const alert = frame.locator('.nebula-media-library [role="alert"]');
                await expect(alert).toHaveText(reason);
                await expect.poll(() => alert.evaluate((element) => {
                    const rect = element.getBoundingClientRect();

                    return rect.top >= 0
                        && element.contains(document.elementFromPoint(rect.x + rect.width / 2, rect.y + 4));
                })).toBe(true);
            });
        });
    }
}

test.describe('a tall refusal on a tablet', () => {
    test.use({ viewport: { width: 768, height: 1024 }, hasTouch: true });

    test('is not left with its first line under the header', async ({ page }) => {
        // Long enough to wrap, so the middle of the message can show while its top is covered.
        const reason = `Cannot delete ${'/var/www/shop/pub/media/wysiwyg/folder'.repeat(5)}: permission denied.`;
        await page.route(/nebulamedia\/browser\/contents/, async (route) => {
            const response = await route.fetch();
            const body = await response.json();
            const file = body.data.files[0];
            if (file) {
                body.data.files = Array.from({ length: 8 }, (_, index) => ({ ...file, id: `${file.id}-${index}` }));
            }
            await route.fulfill({ response, json: body });
        });
        await page.route(/nebulamedia\/browser\/deleteFile/, (route) => route.fulfill({
            json: { success: false, message: reason },
        }));
        await page.goto(adminUrl('nebulamedia/gallery'), { waitUntil: 'domcontentloaded' });

        const frame = page.locator('.nebula-media-gallery');
        await frame.locator('.nebula-media-tile__delete').last().tap();
        const confirm = frame.locator('.nebula-scrim + div');
        await expect(confirm).toBeVisible();

        // The message takes the place of the file list's top. Put that just under the window's edge.
        await frame.locator('.nebula-media-grid-wrap').first().evaluate((list) => {
            document.body.style.paddingBottom = '100vh';
            window.scrollBy(0, list.getBoundingClientRect().top - 18);
        });
        await confirm.getByRole('button', { name: 'Delete', exact: true }).click();

        const alert = frame.locator('.nebula-media-library [role="alert"]');
        await expect(alert).toHaveText(reason);
        // Focus moves first and may scroll the page, so measure after it has landed.
        await expect.poll(() => page.evaluate(() => document.activeElement?.tagName)).not.toBe('BODY');
        await page.evaluate(() => new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done))));
        await expect.poll(() => alert.evaluate((element) => {
            const rect = element.getBoundingClientRect();

            return element.contains(document.elementFromPoint(rect.x + rect.width / 2, rect.y + 4));
        })).toBe(true);
    });
});
