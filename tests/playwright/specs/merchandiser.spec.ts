import { test, expect, Locator, Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * The category merchandiser, end to end.
 *
 * There is one thing this suite exists to prove, and everything else is
 * supporting evidence: **the category's product assignments survive.** The tab
 * this feature replaced posted a membership list built from a truncated page,
 * and Magento deleted every product missing from it — 247 of 347 on a save that
 * only changed the category name. So the assertions here are mostly counts
 * before and after, taken from the page's own reading of
 * `catalog_category_product`.
 *
 * **Self-restoring.** These specs run against a real catalog, so every test
 * that changes an order puts it back and asserts it is back. Nothing here
 * removes a product from a category: a removal that failed to restore would
 * quietly damage the install the next spec runs against, and no assertion is
 * worth that. Removal is covered by the unit suite
 * (`ts/__tests__/merchandiser.test.ts`) and by `WriterTest`, both of which can
 * afford to be destructive.
 *
 * `MERCH_CATEGORY_ID` picks the category. It defaults to 8, which in Luma
 * sample data holds 347 products, so paging is exercised for real rather than
 * assumed.
 */

const CATEGORY_ID = Number(process.env.MERCH_CATEGORY_ID || 8);

const merchandiserUrl = (id: number = CATEGORY_ID): string =>
    adminUrl(`nebula/merchandiser/index/id/${id}`);

/** The cards, in the order the page is showing them. */
function cards(page: Page) {
    return page.locator('[data-merch-id]');
}

async function cardIds(page: Page): Promise<string[]> {
    return await cards(page).evaluateAll((nodes) =>
        nodes.map((n) => (n as HTMLElement).dataset['merchId'] ?? ''));
}

/**
 * The count the page reports, which is read from the assignment table rather
 * than from however many cards happen to be rendered. That distinction is the
 * whole bug this feature was born from, so the helper insists on it.
 */
async function assignedTotal(page: Page): Promise<number> {
    const text = await page.locator('[data-testid="merchandiser"] .nebula-page-subtitle').first().innerText();
    const match = text.match(/(\d+)/);
    expect(match, `Could not read the assigned count from "${text}"`).not.toBeNull();

    return Number(match![1]);
}

async function openMerchandiser(page: Page): Promise<void> {
    await page.goto(merchandiserUrl());
    await expect(page.locator('[data-testid="merchandiser"]')).toBeVisible();
    await expect(cards(page).first()).toBeVisible();
}

/** Move the first card down one place with the keyboard-equivalent button. */
async function nudgeFirstCardDown(page: Page): Promise<void> {
    await cards(page).first().locator('button[aria-label="Move down"]').click();
}

/**
 * Answer the themed confirm dialog the merchandiser raises instead of a native one.
 *
 * @param {Page} page
 * @param {'confirm' | 'cancel'} answer Which dialog button to press.
 * @returns {Promise<void>}
 */
async function answerConfirm(page: Page, answer: 'confirm' | 'cancel'): Promise<void> {
    const dialog = page.locator('#nebula-confirm-dialog');
    await expect(dialog).toBeVisible();
    await dialog.locator(`[data-nebula-confirm-${answer}]`).click();
    await expect(dialog).toBeHidden();
}

/**
 * Save, and wait for the save to have *happened*.
 *
 * The obvious assertion — the Save button goes disabled — is a lie: it is bound
 * to `!dirty || saving`, so it disables the instant the request starts and an
 * outright rejected save passes it. The first run of this suite did exactly
 * that and reported a green save over a POST Magento had CSRF-rejected. The
 * announcement is the only signal that means the server answered `success`.
 */
async function save(page: Page): Promise<void> {
    await page.getByRole('button', { name: 'Save order' }).click();
    // Filtered by the text: Pro adds a second live region of its own to the page.
    await expect(page.locator('[aria-live="polite"]', { hasText: 'Product order saved.' })).toHaveCount(1);
    // Scoped to the merchandiser. Unscoped this counts the admin chrome's own
    // hidden, empty error alerts (the media picker modal ships two), and a
    // successful save fails on a locator that was never about the save.
    await expect(page.locator('[data-testid="merchandiser"] .nebula-alert--error')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Save order' })).toBeDisabled();
}

/**
 * Open the category form and surface the products panel, whichever of the four
 * category view types is configured (`nebula/theme/category_view_type`).
 *
 * The tab is not called the same thing in all four. Under `standard` the tab is
 * labelled "Products in Category"; under `refreshed`, `unified` and
 * `tabbed_sidebar` the tab is "Products" and "Products in Category" is the
 * heading of the section inside it. The first run of this suite hard-coded the
 * `standard` label and found nothing on an install running `refreshed` — a
 * defect in the test, not in the page. Matching on `/^Products/` covers every
 * variant without pinning the suite to one configuration.
 *
 * Panels are server-rendered and hidden with `x-show`, so the panel is attached
 * either way; clicking the tab is what makes it visible.
 */
async function openCategoryProductsPanel(page: Page) {
    await page.goto(adminUrl(`catalog/category/edit/id/${CATEGORY_ID}`));

    // `refreshed` and `unified` can open with the category-tree drawer up, and
    // its scrim swallows every click on the form behind it. Escape is the page's
    // own way out (`@keydown.escape.window="closeDrawer()"`).
    //
    // **Wait for Alpine first.** Escape pressed before Alpine boots goes
    // nowhere, and an `x-show` element Alpine has not processed yet is still
    // painted — which is how an earlier version of this helper sent Escape into
    // the void and then spent thirty seconds watching a scrim eat its clicks.
    //
    // No assertion on the scrim afterwards: there are two on this page (drawer
    // and delete dialog) and asserting on a locator that matches both was itself
    // the last failure. The click below retries until it is actionable, which is
    // the question that actually matters.
    await page.waitForFunction(() => Boolean((window as unknown as { Alpine?: unknown }).Alpine));
    await page.keyboard.press('Escape');

    // Scoped to the form's own tab strip. Unscoped, `/^Products/` also matches
    // the admin menu's "Products Catalog" entry, and which one `.first()`
    // returns is a DOM-order accident rather than a decision.
    const tab = page.locator('nav.nebula-tabs').getByRole('button', { name: /^Products/ });
    if (await tab.count()) {
        await tab.first().click();
    }

    const panel = page.locator('.nebula-merch-tab');
    await expect(panel).toBeVisible();

    return panel;
}

/**
 * Serial, not parallel. Every test here drives the SAME category, and the
 * config runs `fullyParallel` — letting them overlap means one test's Renumber
 * lands in the middle of another's reorder-then-restore. Same reason
 * `saved-views.spec.ts` is serial. Set for the whole file, so the move and pin
 * describes below queue behind these rather than beside them.
 */
test.describe.configure({ mode: 'serial' });

test.describe.serial('Category merchandiser', () => {
    test('the category tab is a door, not an editor', async ({ page }) => {
        const panel = await openCategoryProductsPanel(page);

        // The count is the category's, not the preview's.
        await expect(panel).toContainText(/\d+ products assigned/);

        // The load-bearing assertion: the category form carries no field that
        // Magento's Save could read as a membership list.
        await expect(page.locator('input[name="category_products"]')).toHaveCount(0);
        // The tab has a filter box and a page-size select, which is fine: only a
        // *named* input reaches the POST, and it is a named input that deleted
        // 247 assignments.
        await expect(panel.locator('input[name], select[name]')).toHaveCount(0);

        await expect(panel.getByRole('link', { name: 'Open merchandiser' })).toBeVisible();
    });

    test('the tab link lands on the merchandiser for the same category', async ({ page }) => {
        const panel = await openCategoryProductsPanel(page);
        await panel.getByRole('link', { name: 'Open merchandiser' }).click();

        await expect(page).toHaveURL(new RegExp(`merchandiser/index/id/${CATEGORY_ID}`));
        await expect(cards(page).first()).toBeVisible();
    });

    test('the page reports the real assignment count, not the page size', async ({ page }) => {
        await openMerchandiser(page);

        const total = await assignedTotal(page);
        const rendered = await cards(page).count();

        expect(total).toBeGreaterThan(0);
        expect(rendered).toBeGreaterThan(0);
        // On a category larger than one page these must differ; on a small one
        // they may match. Either way the count may never be *less* than what is
        // on screen, which is the shape the old bug had.
        expect(total).toBeGreaterThanOrEqual(rendered);
    });

    test('reordering saves, survives a reload, and loses nothing', async ({ page }) => {
        await openMerchandiser(page);
        test.skip(await pinCount(page) > 0, 'The category has pins, which keep their own places.');

        const before = await cardIds(page);
        const totalBefore = await assignedTotal(page);
        expect(before.length).toBeGreaterThan(1);

        await nudgeFirstCardDown(page);
        await expect(page.getByRole('button', { name: 'Save order' })).toBeEnabled();

        const reordered = await cardIds(page);
        expect(reordered[0]).toBe(before[1]);
        expect(reordered[1]).toBe(before[0]);

        await save(page);

        // Reload: the order came back from the database, not from memory.
        await openMerchandiser(page);
        expect(await cardIds(page)).toEqual(reordered);
        expect(await assignedTotal(page)).toBe(totalBefore);

        // Put it back, and prove the restore landed too.
        await nudgeFirstCardDown(page);
        await save(page);
        await openMerchandiser(page);
        expect(await cardIds(page)).toEqual(before);
        expect(await assignedTotal(page)).toBe(totalBefore);
    });

    test('undo returns the order to where it started', async ({ page }) => {
        await openMerchandiser(page);

        const before = await cardIds(page);

        await nudgeFirstCardDown(page);
        expect(await cardIds(page)).not.toEqual(before);

        // First, because the Pro pins panel has an Undo button of its own further down.
        await page.getByRole('button', { name: 'Undo', exact: true }).first().click();

        expect(await cardIds(page)).toEqual(before);
        await expect(page.getByRole('button', { name: 'Save order' })).toBeDisabled();
    });

    /**
     * Adding goes through the SHARED picker
     * (`NebulaComponent::snippet/selection.phtml` in `emit_only` mode), not a
     * search box of the merchandiser's own. So this drives the picker's modal
     * and asserts the two things that make the reuse correct: the picker stages
     * nothing, and the merchandiser gains the product.
     *
     * Deliberately does NOT save. Adding a product to a real category and
     * failing to undo it would leave the catalogue changed for every later run.
     */
    test('the shared picker hands a product to the grid without staging it', async ({ page }) => {
        await openMerchandiser(page);

        const before = (await cardIds(page)).length;

        await page.getByRole('button', { name: 'Add products' }).click();

        // Scoped to the picker component. `.nebula-picker-row` is also the
        // admin command palette's row class, and unscoped this locator resolves
        // to the palette — which is visible, enabled, and completely unrelated.
        // Pro mounts a second picker on this page (the pins panel), so it is the
        // one with an open modal, not every picker, that is under test.
        const picker = page.locator('[x-data^="nebulaSelection"]')
            .filter({ has: page.locator('.nebula-scrim:visible') });
        const results = picker.locator('.nebula-picker-row');
        await expect(results.first()).toBeVisible();

        // The picker lists assigned products too, and adding one of those changes nothing.
        const assignedNames = (await cards(page).locator('.nebula-merch__name').allInnerTexts()).map((n) => n.trim());
        const rowNames = (await results.allInnerTexts()).map((n) => n.trim());
        const unassigned = rowNames.findIndex((row) => !assignedNames.some((name) => row.includes(name)));
        expect(unassigned, 'the picker offers a product the category does not hold').toBeGreaterThanOrEqual(0);
        await results.nth(unassigned).click();

        // The modal deliberately stays open after a pick, so several products
        // can be added in one visit. Close it before touching the page behind
        // it: its scrim covers the toolbar.
        await picker.getByRole('button', { name: 'Done' }).click();
        await expect(page.locator('[x-data^="nebulaSelection"] .nebula-scrim:visible')).toHaveCount(0);

        // The merchandiser owns the selection; the picker keeps nothing, which
        // is what stops a membership list from ever reaching the page.
        expect((await cardIds(page)).length).toBe(before + 1);
        await expect(page.locator('[data-testid="merchandiser"] input[name]')).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Save order' })).toBeEnabled();

        // Leave the category as we found it.
        // First, because the Pro pins panel has a Discard button of its own further down.
        await page.getByRole('button', { name: 'Discard' }).first().click();
        await answerConfirm(page, 'confirm');
        await expect(page.getByRole('button', { name: 'Save order' })).toBeDisabled();
        expect((await cardIds(page)).length).toBe(before);
    });

    test('leaving with unsaved changes is guarded', async ({ page }) => {
        await openMerchandiser(page);
        await nudgeFirstCardDown(page);

        // The in-page guard: paging away asks first. Dismissing it keeps the work.
        const next = page.getByRole('button', { name: 'Next' });
        if (await next.isVisible()) {
            await next.click();
            await answerConfirm(page, 'cancel');
            await expect(page.getByRole('button', { name: 'Save order' })).toBeEnabled();
        }

        // Discard is the deliberate way out, and it restores the saved order.
        await page.getByRole('button', { name: 'Discard' }).first().click();
        await answerConfirm(page, 'confirm');
        await expect(page.getByRole('button', { name: 'Save order' })).toBeDisabled();
    });

    test('a card says what a product is, not nothing', async ({ page }) => {
        await openMerchandiser(page);

        // Every card carries its own chips; at least one product on a Luma
        // category page is a configurable parent, and it must say so rather
        // than render an empty badge area.
        const chips = page.locator('[data-merch-id] .nebula-chip');
        await expect(chips.first()).toBeVisible();
    });

    test('every announcement lands in a live region a screen reader will read', async ({ page }) => {
        await openMerchandiser(page);
        await nudgeFirstCardDown(page);

        // Filtered by the text: Pro adds a live region of its own, so a bare count is not stable.
        await expect(page.locator('[aria-live="polite"]', { hasText: /moved to position/i })).toHaveCount(1);
    });

    test('Renumber compacts the whole category without changing membership', async ({ page }) => {
        await openMerchandiser(page);

        const totalBefore = await assignedTotal(page);
        const idsBefore = await cardIds(page);

        await page.getByRole('button', { name: 'Renumber' }).click();

        await expect(cards(page).first()).toBeVisible();
        expect(await assignedTotal(page)).toBe(totalBefore);
        // Renumber rewrites positions; it must not reorder or drop anything.
        expect(await cardIds(page)).toEqual(idsBefore);
    });

    for (const width of [1440, 390]) {
        test(`the move dialog is centred in a ${width}px viewport and hands focus back`, async ({ page }) => {
            await page.setViewportSize({ width, height: 900 });
            await openMerchandiser(page);

            const opener = cards(page).first().locator('button[aria-label="Move to position"]');
            const dialog = page.locator('dialog.nebula-merch__move');

            for (const close of ['Escape', 'Cancel']) {
                await opener.click();
                await expect(dialog).toBeVisible();

                const box = await dialog.boundingBox();
                const viewport = page.viewportSize()!;
                expect(box).not.toBeNull();
                expect(Math.abs(box!.x + box!.width / 2 - viewport.width / 2)).toBeLessThan(2);
                expect(Math.abs(box!.y + box!.height / 2 - viewport.height / 2)).toBeLessThan(2);

                if (close === 'Escape') {
                    await page.keyboard.press('Escape');
                } else {
                    await dialog.getByRole('button', { name: 'Cancel' }).click();
                }
                await expect(dialog).toBeHidden();
                await expect(opener).toBeFocused();
            }
        });
    }

    test('Cancel on the replace dialog leaves the order untouched', async ({ page }) => {
        await openMerchandiser(page);

        const idsBefore = await cardIds(page);
        const strategy = page.locator('[data-testid="merchandiser"] select').first();
        const automatic = await strategy.locator('option').evaluateAll((options) =>
            (options as HTMLOptionElement[]).map((o) => o.value).filter((v) => v !== 'manual'));
        test.skip(automatic.length === 0, 'No automatic order strategy is installed.');

        const bulkRequests: string[] = [];
        page.on('request', (request) => {
            if (request.method() === 'POST' && request.url().includes('/merchandiser/bulk')) {
                bulkRequests.push(request.url());
            }
        });

        await strategy.selectOption(automatic[0]);
        await page.getByRole('button', { name: 'Apply' }).click();

        await answerConfirm(page, 'cancel');
        expect(bulkRequests, 'Cancel must not send the strategy to the server').toEqual([]);

        await page.reload();
        await expect(cards(page).first()).toBeVisible();
        expect(await cardIds(page)).toEqual(idsBefore);
    });

    test('the filter box narrows the grid, clearing restores it, no match says so', async ({ page }) => {
        await openMerchandiser(page);

        const filter = page.locator('[data-merch-filter]');
        const idsBefore = await cardIds(page);
        const totalBefore = await assignedTotal(page);

        const sku = (await page.locator('.nebula-merch__meta').first().innerText()).trim();
        const pageRequest = page.waitForRequest((r) => r.url().includes('/merchandiser/page') && r.url().includes('q='));
        await filter.fill(sku);
        expect((await pageRequest).url()).toContain(`q=${encodeURIComponent(sku)}`);

        await expect.poll(() => assignedTotal(page)).toBeLessThan(totalBefore);
        expect(await cards(page).count()).toBeGreaterThan(0);
        await expect(cards(page).first().locator('.nebula-merch__meta')).toContainText(sku);

        await filter.fill('zzz-no-such-product-zzz');
        await expect(page.locator('[data-merch-empty]')).toBeVisible();
        await expect(cards(page)).toHaveCount(0);

        await filter.fill('');
        await expect(page.locator('[data-merch-empty]')).toBeHidden();
        await expect.poll(() => cardIds(page)).toEqual(idsBefore);
        expect(await assignedTotal(page)).toBe(totalBefore);
    });

    test('multi select: click, shift-click, select all, bulk move is one undo step, bulk remove stays unsaved', async ({ page }) => {
        await openMerchandiser(page);

        const idsBefore = await cardIds(page);
        const select = (n: number) => cards(page).nth(n).locator('[data-merch-select]');
        const count = page.locator('[data-merch-selected-count]');

        await select(1).click();
        await select(3).click({ modifiers: ['Shift'] });
        await expect(count).toContainText('3');

        await page.locator('[data-merch-bulk-rank]').fill('1');
        await page.locator('[data-merch-bulk-move]').click();
        const moved = [idsBefore[1], idsBefore[2], idsBefore[3], idsBefore[0], ...idsBefore.slice(4)];
        expect(await cardIds(page)).toEqual(moved);

        await page.getByRole('button', { name: 'Undo', exact: true }).first().click();
        expect(await cardIds(page)).toEqual(idsBefore);
        await expect(page.getByRole('button', { name: 'Save order' })).toBeDisabled();

        await page.locator('[data-merch-select-all]').click();
        await expect(count).toContainText(String(idsBefore.length));
        await page.locator('[data-merch-bulk-remove]').click();
        await expect(cards(page)).toHaveCount(0);

        await page.getByRole('button', { name: 'Undo', exact: true }).first().click();
        expect(await cardIds(page)).toEqual(idsBefore);
    });
});

/** A card by product id, wherever it sits on the page. */
function card(page: Page, id: string) {
    return page.locator(`[data-merch-id="${id}"]`);
}

/** Pins can reorder what a move produces, so the move test only runs on a category with none. */
async function pinCount(page: Page): Promise<number> {
    const panel = page.locator('section[aria-labelledby="nebula-merch-pins-title"]');
    if (await panel.count() === 0) {
        return 0;
    }

    return await panel.locator('ol[aria-label="Pinned products, in order"] > li').count();
}

/**
 * Move to position takes a rank in the whole category, so the product leaves the page it was
 * on. Both directions are asserted, and the move is undone, because a move that lands on page 2
 * and cannot come back would leave the category changed for every later run.
 */
test.describe.serial('Merchandiser move to position', () => {
    test('moves a product to another page and back', async ({ page }) => {
        await openMerchandiser(page);
        test.skip(await pinCount(page) > 0, 'The category has pins, which keep their own places.');

        const totalBefore = await assignedTotal(page);
        const firstPage = await cardIds(page);
        test.skip(totalBefore <= firstPage.length, 'The category fits on one page.');

        const moved = firstPage[0];
        const rank = firstPage.length + 1;

        await card(page, moved).getByRole('button', { name: 'Move to position' }).click();
        const dialog = page.locator('dialog.nebula-merch__move');
        await expect(dialog).toBeVisible();
        await dialog.locator('#merch-move-rank').fill(String(rank));
        await dialog.getByRole('button', { name: 'Move', exact: true }).click();
        await expect(dialog).toBeHidden();

        await openMerchandiser(page);
        expect(await assignedTotal(page)).toBe(totalBefore);
        const afterFirst = await cardIds(page);
        expect(afterFirst, 'the product left the first page').not.toContain(moved);
        expect(afterFirst[0]).toBe(firstPage[1]);

        await page.getByRole('button', { name: 'Next' }).click();
        await expect(card(page, moved)).toBeVisible();
        const second = await cardIds(page);
        expect(second.indexOf(moved) + 1 + afterFirst.length, 'it landed on the rank asked for').toBe(rank);

        await card(page, moved).getByRole('button', { name: 'Move to position' }).click();
        await expect(dialog).toBeVisible();
        await dialog.locator('#merch-move-rank').fill('1');
        await dialog.getByRole('button', { name: 'Move', exact: true }).click();
        await expect(dialog).toBeHidden();

        await openMerchandiser(page);
        expect(await cardIds(page)).toEqual(firstPage);
        expect(await assignedTotal(page)).toBe(totalBefore);
    });
});

/**
 * Saving pins reloads the page, so the click is paired with the reload it causes. Reading the
 * grid straight after the click would read the page that is about to be replaced.
 */
async function savePins(page: Page): Promise<void> {
    await Promise.all([
        page.waitForEvent('load'),
        page.getByRole('button', { name: 'Save pins' }).click(),
    ]);
    await expect(cards(page).first()).toBeVisible();
}

/**
 * Type into the shared picker's search box and wait for the answer to that search, so the results
 * asserted next are the ones the typing produced and not the list that was there before.
 */
async function searchPicker(page: Page, picker: Locator, query: string): Promise<void> {
    await Promise.all([
        page.waitForResponse((response) => response.url().includes('/pinsearch') && response.ok()),
        picker.getByLabel('Search', { exact: true }).fill(query),
    ]);
}

function escapeRegExp(text: string): string {
    return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/**
 * Nebula Pro's Pinned products panel. Skipped where Pro is absent, because the panel is Pro's.
 * The pin is removed again and the grid's original order is asserted back, so a failed unpin
 * shows up here rather than in the next suite.
 */
test.describe.serial('Merchandiser pins (Pro)', () => {
    const panelOf = (page: Page) => page.locator('section[aria-labelledby="nebula-merch-pins-title"]');

    test('a pinned product goes to the top and stays there', async ({ page }) => {
        await openMerchandiser(page);
        const panel = panelOf(page);
        test.skip(await panel.count() === 0, 'Nebula Pro merchandiser is not installed.');
        test.skip(await pinCount(page) > 0, 'The category already has pins.');

        const before = await cardIds(page);
        expect(before.length).toBeGreaterThan(2);
        const target = before[2];
        const name = (await card(page, target).locator('.nebula-merch__name').innerText()).trim();

        const picker = panel.locator('[data-merch-pin-picker]');
        const results = picker.locator('.nebula-picker-row');
        const resultNamed = results.filter({ has: page.locator('.nebula-picker-row__title', { hasText: new RegExp(`^${escapeRegExp(name)}$`) }) });

        await picker.getByRole('button', { name: 'Pin a product' }).click();
        await searchPicker(page, picker, name);
        await expect(resultNamed).toHaveCount(1);
        await resultNamed.click();
        await expect(panel.locator('ol > li[data-merch-pin]')).toHaveCount(1);
        await expect(panel.locator('ol > li[data-merch-pin]')).toHaveAttribute('data-merch-pin-id', target);

        // The picker stays open for more picks and leaves the pinned product out of its results.
        await expect(resultNamed).toHaveCount(0);
        await picker.getByRole('button', { name: 'Done' }).click();

        await savePins(page);

        expect((await cardIds(page))[0]).toBe(target);
        await expect(card(page, target)).toContainText('Pinned');
        expect(await pinCount(page)).toBe(1);

        // Pins win over a manual move: nudging the pin down one place must not unseat it.
        await card(page, target).getByRole('button', { name: 'Move down' }).click();
        await save(page);
        await openMerchandiser(page);
        expect((await cardIds(page))[0]).toBe(target);
        expect(await pinCount(page), 'the pin survives a fresh page load').toBe(1);

        await panelOf(page).getByRole('button', { name: 'Unpin' }).click();
        await savePins(page);
        expect(await pinCount(page)).toBe(0);
        await expect(card(page, target)).not.toContainText('Pinned');

        // The pin left the product at the top; put the category back the way it was found.
        await card(page, target).getByRole('button', { name: 'Move down' }).click();
        await card(page, target).getByRole('button', { name: 'Move down' }).click();
        await save(page);
        await openMerchandiser(page);
        expect(await cardIds(page)).toEqual(before);
    });

    test('pins from cards, reorders by drag, undoes, saves and unpins', async ({ page }) => {
        await openMerchandiser(page);
        const panel = panelOf(page);
        test.skip(await panel.count() === 0, 'Nebula Pro merchandiser is not installed.');
        test.skip(await pinCount(page) > 0, 'The category already has pins.');
        test.skip(
            await card(page, (await cardIds(page))[0]).locator('[data-merch-card-pin]').count() === 0,
            'The pin control on cards is not installed.',
        );

        const before = await cardIds(page);
        expect(before.length).toBeGreaterThan(3);
        const [first, second] = [before[2], before[3]];
        const pinned = panel.locator('ol > li[data-merch-pin]');

        await card(page, first).locator('[data-merch-card-pin]').click();
        await card(page, second).locator('[data-merch-card-pin]').click();
        await expect(pinned).toHaveCount(2);
        await expect(card(page, second).locator('[data-merch-card-pin]')).toHaveAttribute('aria-pressed', 'true');

        await pinned.nth(1).dragTo(pinned.nth(0));
        await expect(pinned.first()).toHaveAttribute('data-merch-pin-id', second);

        await panel.getByRole('button', { name: 'Undo' }).click();
        await expect(pinned.first()).toHaveAttribute('data-merch-pin-id', first);

        await pinned.nth(1).getByRole('button', { name: 'Move up' }).click();
        await expect(pinned.first()).toHaveAttribute('data-merch-pin-id', second);

        await savePins(page);
        expect((await cardIds(page)).slice(0, 2)).toEqual([second, first]);

        await pinned.nth(1).getByRole('button', { name: 'Unpin' }).click();
        await expect(pinned).toHaveCount(1);
        await panel.getByRole('button', { name: 'Undo' }).click();
        await expect(pinned).toHaveCount(2);

        await card(page, first).locator('[data-merch-card-pin]').click();
        await card(page, second).locator('[data-merch-card-pin]').click();
        await expect(pinned).toHaveCount(0);
        await savePins(page);
        expect(await pinCount(page)).toBe(0);

        for (let target = 0; target < before.length; target++) {
            const id = before[target];
            while ((await cardIds(page)).indexOf(id) > target) {
                await card(page, id).getByRole('button', { name: 'Move up' }).click();
            }
        }
        await save(page);
        await openMerchandiser(page);
        expect(await cardIds(page)).toEqual(before);
    });
});
