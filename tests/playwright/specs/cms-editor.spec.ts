import { test, expect, Page, Locator } from '@playwright/test';
import { adminUrl } from '../support/env';
import { NebulaGridPage } from '../pages/NebulaGridPage';

/**
 * The Nebula Content editor (Nebula Pro, `module-nebula-cms`), end to end.
 *
 * WHY THIS SUITE EXISTS
 *
 * On 2026-08-12 three defects were found by hand in one afternoon, all of them in code that had
 * been written carefully, reviewed, and committed with long explanations:
 *
 *   1. the image picker opened EMPTY inside the editor, because the editor declares its own copy
 *      of the picker block and a refactor updated the two hosts it knew about;
 *   2. the outline could not reorder ANYTHING — every drop appended to the end of a list, so
 *      dropping a row onto the row above it sent it to the bottom of the page;
 *   3. a container's empty child list sits in the visual gap between two siblings, tinted itself
 *      as a valid target, and then silently refused the drop.
 *
 * None of the three is reachable from a unit test and all three die instantly to a test that opens
 * the editor and moves something. That is the whole design brief here.
 *
 * WHAT IT RUNS AGAINST
 *
 * The CMS page `fixtures/seed.php` creates (`nebula-playwright-page`), resolved through the CMS
 * grid so the suite never touches a real page. Override with `NEBULA_CMS_PAGE_ID` to point it
 * somewhere else.
 *
 * **It never publishes.** Every save here is `mode=draft`, which writes a version row and leaves
 * the live content column — and therefore the storefront — alone. The original tree is captured
 * before the first test and put back after the last one.
 *
 * ON DRIVING THE DRAG
 *
 * Native HTML5 drag-and-drop cannot be driven with synthetic mouse movement: `mouse.down()` /
 * `mouse.move()` never produce a `dragstart`, so `dragTo()` does nothing here. These tests
 * dispatch the real event sequence with a shared `DataTransfer`, which exercises the editor's own
 * handlers and its placement rules exactly as the browser would call them. What it does NOT prove
 * is the browser's drag engine itself (the ghost image, the auto-scroll), and that is the honest
 * limit of this file.
 */

/**
 * SERIAL, and it has to be.
 *
 * The suite config is `fullyParallel`, which is right for specs that only read. Every test here
 * writes to the SAME CMS page — one entity, one draft row — so under parallel workers each worker
 * captures its "original" tree from whatever another worker had just left behind, and one worker's
 * `afterAll` restore lands in the middle of another worker's save/reload. That failed exactly the
 * way a shared fixture always does: green when the ordering happened to work out, red afterwards,
 * with a diff that points at the editor rather than at the suite.
 */
test.describe.configure({ mode: 'serial' });

const SEEDED_IDENTIFIER = process.env.NEBULA_CMS_IDENTIFIER || 'nebula-playwright-page';

let pageId = process.env.NEBULA_CMS_PAGE_ID || '';
/** The tree the fixture page holds before this suite runs, restored at the end. */
let originalTree = '';

const editorUrl = (id: string): string => adminUrl(`nebula_cms/editor/index/type/cms_page/id/${id}`);

/** Find the seeded page in the CMS grid and read its id out of the edit link. */
async function resolvePageId(page: Page): Promise<string> {
    if (pageId) {
        return pageId;
    }

    const grid = new NebulaGridPage(page);
    await grid.goto('cms/page/');
    await grid.expectLoaded();
    await grid.applyTextFilter('identifier', SEEDED_IDENTIFIER);

    const href = await page.locator('a[href*="cms/page/edit/page_id/"]').first().getAttribute('href');
    const match = (href || '').match(/page_id\/(\d+)/);
    expect(
        match,
        `No CMS page with identifier "${SEEDED_IDENTIFIER}" — run fixtures/seed.php first`
    ).not.toBeNull();

    pageId = match![1];

    return pageId;
}

/** The editor's own state, read from the Alpine component the page is running. */
async function editorState(page: Page) {
    return page.evaluate(() => {
        const host = document.querySelector('[x-data*="nebulaCmsEditor"]');
        const data = (window as any).Alpine.$data(host);
        const shape = (nodes: any[]): string => nodes
            .map((n) => (n.name || n.type) + (n.children && n.children.length ? `[${shape(n.children)}]` : ''))
            .join(',');

        return {
            shape: shape(data.tree),
            status: data.status as string,
            dirty: !!data.dirty,
            recovered: !!data.recovered,
            leavePending: !!data.leavePending,
            hasTreeModel: !!(window as any).NebulaCmsTree,
        };
    });
}

/**
 * Build a fixture tree through the component's own add API.
 *
 * Clicking the Add panel for every node would make each reorder test a test of the Add panel, and
 * the Add panel has its own test below. `names` label the nodes so an assertion reads like the
 * outline looks.
 */
async function seedTree(page: Page, build: Array<{ type: string; name: string; into?: string }>) {
    await page.evaluate((nodes) => {
        const host = document.querySelector('[x-data*="nebulaCmsEditor"]');
        const data = (window as any).Alpine.$data(host);
        const byName: Record<string, any> = {};

        data.tree.length = 0;
        for (const spec of nodes) {
            const node = spec.into
                ? data.addToParent(spec.type, byName[spec.into])
                : data.addToStage(spec.type);
            if (!node) {
                throw new Error(`Could not add ${spec.type}${spec.into ? ' into ' + spec.into : ''}`);
            }
            node.name = spec.name;
            byName[spec.name] = node;
        }
    }, build);

    // The outline is an x-for over the tree; wait for the rows rather than for a timeout.
    await expect(row(page, build[0].name)).toBeVisible();
}

/**
 * The editor's polite live region — the one that narrates keyboard moves.
 *
 * Anchored on the status role, not on `[aria-live]`: the toast container is a live region too, so
 * the looser selector matches two elements and Playwright refuses it.
 */
function liveRegion(page: Page): Locator {
    return page.locator('.nebula-cms-sr-only[role="status"]');
}

/** An outline row, by the name shown on it. */
function row(page: Page, name: string): Locator {
    return page.locator('.nebula-cms-tree__body .nebula-cms-node')
        .filter({ has: page.locator('.nebula-cms-node__name', { hasText: new RegExp(`^${name}$`) }) })
        .first();
}

/** The child-list drop zone belonging to a container row. */
function childZone(page: Page, name: string): Locator {
    return row(page, name).locator('xpath=following-sibling::*[contains(@class,"nebula-cms-node__children")][1]');
}

/**
 * Dispatch a full HTML5 drag from `source` onto `target`.
 *
 * `half` picks where in the target the pointer lets go: the editor reads the top half as "insert
 * before this row" and the bottom half as "insert after it", so the position is part of the
 * gesture rather than a separate affordance.
 */
async function dragOnto(page: Page, source: Locator, target: Locator, half: 'top' | 'bottom' = 'top') {
    const box = await target.boundingBox();
    expect(box, 'drop target has no box — is it visible?').not.toBeNull();

    const point = {
        clientX: box!.x + box!.width / 2,
        clientY: box!.y + box!.height * (half === 'top' ? 0.25 : 0.75),
    };

    const dataTransfer = await page.evaluateHandle(() => new DataTransfer());
    await source.dispatchEvent('dragstart', { dataTransfer });
    await target.dispatchEvent('dragenter', { dataTransfer, ...point });
    await target.dispatchEvent('dragover', { dataTransfer, ...point });
    await target.dispatchEvent('drop', { dataTransfer, ...point });
    await source.dispatchEvent('dragend', { dataTransfer });
    await dataTransfer.dispose();
}

async function openEditor(page: Page) {
    await page.goto(editorUrl(pageId));
    await expect(page.locator('.nebula-cms-editor')).toBeVisible();
    await expect(page.locator('.nebula-cms-tree__body')).toBeVisible();
}

test.beforeAll(async ({ browser }) => {
    const page = await browser.newPage();
    await resolvePageId(page);
    await openEditor(page);
    originalTree = await page.evaluate(() => {
        const host = document.querySelector('[x-data*="nebulaCmsEditor"]');

        return JSON.stringify((window as any).Alpine.$data(host).tree);
    });
    await page.close();
});

test.afterAll(async ({ browser }) => {
    // Put the fixture page back the way it was found, as a draft — the live content was never
    // touched, so this only tidies the editor's own resume point.
    const page = await browser.newPage();
    await openEditor(page);
    await page.evaluate(async (tree) => {
        const host = document.querySelector('[x-data*="nebulaCmsEditor"]');
        const data = (window as any).Alpine.$data(host);
        data.tree = JSON.parse(tree);
        await data.save('draft');
        data.clearSnapshot();
    }, originalTree);
    await page.close();
});

test.beforeEach(async ({ page }) => {
    // The recovery offer is per page+store and survives reloads by design, so each test starts
    // without one — otherwise the first test's leftovers decide the last test's result.
    await page.goto(editorUrl(pageId));
    await page.evaluate(() => window.localStorage.clear());
    await openEditor(page);
});

test.describe('the editor shell', () => {
    test('loads with the outline, the preview and a usable image picker', async ({ page }) => {
        await expect(page.locator('.nebula-cms-editor__iframe')).toBeVisible();
        expect((await editorState(page)).hasTreeModel, 'nebula-cms-tree.js did not load').toBe(true);

        // The picker modal's BODY, not just its frame. It rendered as a head and a footer with
        // nothing between them for as long as the editor declared its own copy of the block
        // without the child blocks the template now asks for.
        await expect(page.locator('.nebula-media-picker .nebula-media-manager')).toHaveCount(1);
    });

    test('an empty page says so, rather than looking broken', async ({ page }) => {
        // An empty page still renders the theme's header and footer, so without this the preview
        // looks like a working site with nothing in it and the author cannot tell whether the
        // editor failed or the page is genuinely blank.
        await page.evaluate(() => {
            const host = document.querySelector('[x-data*="nebulaCmsEditor"]');
            (window as any).Alpine.$data(host).tree.length = 0;
        });

        const blank = page.locator('.nebula-cms-editor__blank');
        await expect(blank).toBeVisible();
        await expect(blank).toContainText('no content yet');

        await blank.getByRole('button', { name: 'Add a block' }).click();
        await expect(page.locator('.nebula-cms-add')).toBeVisible();
    });

    test('adds a component from the Add panel', async ({ page }) => {
        await page.evaluate(() => {
            const host = document.querySelector('[x-data*="nebulaCmsEditor"]');
            (window as any).Alpine.$data(host).tree.length = 0;
        });

        // Scoped to the outline's footer: the empty-page overlay carries a button with the same
        // accessible name, so an unscoped match is ambiguous the moment the tree is empty — which
        // is exactly the state this test sets up.
        await page.locator('.nebula-cms-tree__foot').getByRole('button', { name: 'Add a Block' }).click();
        const card = page.locator('.nebula-cms-add .nebula-cms-card')
            .filter({ has: page.locator('.nebula-cms-card__label', { hasText: /^Row$/ }) });
        await card.first().click();

        await expect(page.locator('.nebula-cms-tree__body .nebula-cms-node')).toHaveCount(1);
        expect((await editorState(page)).shape).toBe('row');
    });
});

test.describe('reordering the outline', () => {
    test('moves a row above the one before it', async ({ page }) => {
        await seedTree(page, [
            { type: 'row', name: 'A' },
            { type: 'row', name: 'B' },
            { type: 'row', name: 'C' },
        ]);

        await dragOnto(page, row(page, 'C'), row(page, 'A'), 'top');

        // Before the fix this read "A,B,C": the drop appended, so the row it was dropped ON kept
        // its place and the dragged row went to the end — where it already was.
        expect((await editorState(page)).shape).toBe('C,A,B');
    });

    test('lands a downward move where it was aimed', async ({ page }) => {
        await seedTree(page, [
            { type: 'row', name: 'A' },
            { type: 'row', name: 'B' },
            { type: 'row', name: 'C' },
        ]);

        await dragOnto(page, row(page, 'A'), row(page, 'C'), 'bottom');

        expect((await editorState(page)).shape).toBe('B,C,A');
    });

    test('reorders past a container that will not take the drop', async ({ page }) => {
        // THE BANNER CASE. The Banner's own (empty) child list occupies the gap between its row
        // and the next one, which is exactly where an author aims to drop between them. A Banner
        // takes buttons and nothing else, so that zone used to tint and then swallow the drop.
        await seedTree(page, [
            { type: 'row', name: 'R' },
            { type: 'banner', name: 'B', into: 'R' },
            { type: 'heading', name: 'H1', into: 'R' },
            { type: 'heading', name: 'H2', into: 'R' },
        ]);

        await dragOnto(page, row(page, 'H2'), childZone(page, 'B'));

        expect((await editorState(page)).shape).toBe('R[B,H2,H1]');
    });

    test('still drops into a container that will take it', async ({ page }) => {
        await seedTree(page, [
            { type: 'row', name: 'R' },
            { type: 'banner', name: 'B', into: 'R' },
            { type: 'button', name: 'BTN', into: 'R' },
        ]);

        await dragOnto(page, row(page, 'BTN'), childZone(page, 'B'));

        expect((await editorState(page)).shape).toBe('R[B[BTN]]');
    });

    test('a refused move changes nothing', async ({ page }) => {
        // Only layout containers may sit at the root, so a Heading dropped there must be a no-op
        // — not a node that disappears because it was detached before the rule was checked.
        await seedTree(page, [
            { type: 'row', name: 'R' },
            { type: 'heading', name: 'H', into: 'R' },
            { type: 'row', name: 'R2' },
        ]);

        await dragOnto(page, row(page, 'H'), row(page, 'R2'), 'top');

        expect((await editorState(page)).shape).toBe('R[H],R2');
    });
});

test.describe('reordering without a mouse', () => {
    /*
     * The editor registered no keyboard handler at all until 2026-08-12, so structure could only be
     * changed by dragging. Unlike the drag tests above, these need no synthetic events: this is a
     * real key press on a real focused element, which is exactly how an author would do it.
     */
    test('Alt with the arrows moves the focused row', async ({ page }) => {
        await seedTree(page, [
            { type: 'row', name: 'A' },
            { type: 'row', name: 'B' },
            { type: 'row', name: 'C' },
        ]);

        await row(page, 'C').focus();
        await page.keyboard.press('Alt+ArrowUp');
        expect((await editorState(page)).shape).toBe('A,C,B');

        // Focus has to follow the row, or the second press goes nowhere and the feature is
        // unusable after one keystroke.
        await page.keyboard.press('Alt+ArrowUp');
        expect((await editorState(page)).shape).toBe('C,A,B');
    });

    test('stops at the end of the list instead of wrapping', async ({ page }) => {
        await seedTree(page, [{ type: 'row', name: 'A' }, { type: 'row', name: 'B' }]);

        await row(page, 'A').focus();
        await page.keyboard.press('Alt+ArrowUp');

        expect((await editorState(page)).shape).toBe('A,B');
        await expect(liveRegion(page)).toContainText('cannot move there');
    });

    test('moves a node into and back out of a container', async ({ page }) => {
        await seedTree(page, [
            { type: 'row', name: 'R' },
            { type: 'banner', name: 'B', into: 'R' },
            { type: 'button', name: 'BTN', into: 'R' },
        ]);

        await row(page, 'BTN').focus();
        await page.keyboard.press('Alt+ArrowRight');
        expect((await editorState(page)).shape).toBe('R[B[BTN]]');

        await page.keyboard.press('Alt+ArrowLeft');
        expect((await editorState(page)).shape).toBe('R[B,BTN]');
    });

    test('says what it did, for anyone not watching the outline', async ({ page }) => {
        await seedTree(page, [{ type: 'row', name: 'A' }, { type: 'row', name: 'B' }]);

        await row(page, 'A').focus();
        await page.keyboard.press('Alt+ArrowDown');

        await expect(liveRegion(page)).toContainText('A moved to position 2 of 2, at the top level.');
    });

    test('plain arrows move focus rather than the row', async ({ page }) => {
        await seedTree(page, [{ type: 'row', name: 'A' }, { type: 'row', name: 'B' }]);

        await row(page, 'A').focus();
        await page.keyboard.press('ArrowDown');

        expect((await editorState(page)).shape).toBe('A,B');
        await expect(row(page, 'B')).toBeFocused();
    });
});

test.describe('reachable without a mouse', () => {
    /*
     * Every panel and dialog in the editor could only be dismissed by finding its close button or
     * clicking its scrim. That is a keyboard trap in everything but name: an author could open a
     * slide-over and have no way back out. None of them declared itself a dialog either, so a
     * screen reader announced a slab of content with no name and no boundary.
     */
    test('Escape closes the panel on top', async ({ page }) => {
        await page.evaluate(() => {
            const d = (window as any).Alpine.$data(document.querySelector('[x-data*="nebulaCmsEditor"]'));
            d.versionsOpen = true;
        });
        // The app-menu item carries the same words, so anchor on the dialog's own title.
        await expect(page.locator('#nebula-cms-dlg-versions')).toBeVisible();

        await page.keyboard.press('Escape');

        await expect
            .poll(() => page.evaluate(() => {
                const d = (window as any).Alpine.$data(document.querySelector('[x-data*="nebulaCmsEditor"]'));
                return d.versionsOpen;
            }))
            .toBe(false);
    });

    test('Escape unwinds one layer at a time', async ({ page }) => {
        // A confirm sits over a panel. Dismissing the confirm must not also throw away the panel
        // behind it, or one keypress undoes two decisions.
        await page.evaluate(() => {
            const d = (window as any).Alpine.$data(document.querySelector('[x-data*="nebulaCmsEditor"]'));
            d.versionsOpen = true;
            d.clearCanvasOpen = true;
        });
        await page.waitForTimeout(200);

        await page.keyboard.press('Escape');

        const state = await page.evaluate(() => {
            const d = (window as any).Alpine.$data(document.querySelector('[x-data*="nebulaCmsEditor"]'));
            return { confirm: d.clearCanvasOpen, panel: d.versionsOpen };
        });
        expect(state.confirm, 'the confirm should have closed').toBe(false);
        expect(state.panel, 'the panel behind it should still be open').toBe(true);
    });

    test('panels announce themselves as named dialogs', async ({ page }) => {
        await page.evaluate(() => {
            const d = (window as any).Alpine.$data(document.querySelector('[x-data*="nebulaCmsEditor"]'));
            d.settingsOpen = true;
        });

        const dialog = page.locator('.nebula-cms-drawer[role="dialog"]').filter({ hasText: 'Page settings' }).first();
        await expect(dialog).toHaveAttribute('aria-modal', 'true');

        const labelId = await dialog.getAttribute('aria-labelledby');
        expect(labelId, 'the dialog carries no label').toBeTruthy();
        await expect(page.locator('#' + labelId)).toContainText('Page settings');
    });
});

test.describe('rendering content the editor did not build', () => {
    /*
     * Every component, with an EMPTY data bag, through the real render endpoint.
     *
     * This is not a hypothetical payload. A node acquires its defaults when the editor creates it,
     * so any node that did not come from the editor arrives without them: content seeded
     * programmatically, imported from another install, written by an integration — and, the case
     * that will happen to every component eventually, content authored BEFORE a new field was added
     * to its definition.
     *
     * The bug that prompted this shipped in `banner.phtml`, and it is worth naming because the
     * shape is easy to write again:
     *
     *     in_array($data['variant'] ?? 'default', [...], true) ? $data['variant'] : 'default'
     *
     * The `??` guards the CHECK and not the USE. With the key missing the check passes on the
     * fallback, then the true branch reads the key that is not there. In CLI the warning is
     * invisible; in a real request Magento's developer-mode handler turns it into a 500 — so a
     * whole category hero rendered as nothing, silently, and only over HTTP.
     */
    test('every component renders with no data at all', async ({ page }) => {
        // Three minutes, because this is N SEQUENTIAL SERVER ROUND TRIPS in one evaluate: one
        // render POST per registered component, and the registry is over twenty. At the default
        // sixty it timed out on loaded runs while passing alone — and it timed out INSIDE the
        // loop, so it proved nothing about the components it had not reached yet, which is worse
        // than a plain red. The assertion is unchanged; only the room to finish it is.
        test.setTimeout(180_000);

        const result = await page.evaluate(async () => {
            const host = document.querySelector('[x-data*="nebulaCmsEditor"]');
            const data = (window as any).Alpine.$data(host);
            const failures: Array<{ type: string; status: number; reason: string }> = [];

            for (const type of Object.keys(data.components)) {
                const body = new FormData();
                body.append('tree', JSON.stringify([{ uid: 'probe', type, data: {}, children: [] }]));
                body.append('form_key', data.formKey);

                const response = await fetch(data.renderUrl, {
                    method: 'POST',
                    body,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });

                if (!response.ok) {
                    const text = await response.text();
                    const match = text.match(/(ErrorException|Error|Exception)[^<]{0,160}/);
                    failures.push({ type, status: response.status, reason: match ? match[0] : 'unknown' });
                }
            }

            return { checked: Object.keys(data.components).length, failures };
        });

        expect(result.checked, 'no components were checked — did the registry load?').toBeGreaterThan(15);
        expect(result.failures, JSON.stringify(result.failures, null, 1)).toEqual([]);
    });
});

test.describe('the preview', () => {
    /*
     * The editor used to POST the whole tree and replace the preview's whole innerHTML on every
     * edit, so typing a word rebuilt the page: scroll lost, images and video restarted, animations
     * back to frame one. It now asks the server for the NODES that changed and swaps those.
     *
     * The assertions are about IDENTITY rather than content, because "the right text appeared" is
     * equally true of a full rebuild. Marking an untouched element and checking the mark survives
     * is what distinguishes a patch from a replace.
     */
    const mark = (page: Page, uidVar: string) => page.evaluate((v) => {
        const frame = document.querySelector('.nebula-cms-editor__iframe') as HTMLIFrameElement;
        const doc = frame.contentDocument!;
        const el = doc.querySelector(`[data-nebula-uid="${v}"]`) as any;
        el.__marked = true;

        return !!el;
    }, uidVar);

    const isStillMarked = (page: Page, uidVar: string) => page.evaluate((v) => {
        const frame = document.querySelector('.nebula-cms-editor__iframe') as HTMLIFrameElement;
        const doc = frame.contentDocument!;
        const el = doc.querySelector(`[data-nebula-uid="${v}"]`) as any;

        return !!(el && el.__marked);
    }, uidVar);

    const uidOf = (page: Page, name: string) => page.evaluate((n) => {
        const host = document.querySelector('[x-data*="nebulaCmsEditor"]');
        const data = (window as any).Alpine.$data(host);
        const find = (nodes: any[]): any => {
            for (const node of nodes) {
                if (node.name === n) return node;
                const hit = find(node.children || []);
                if (hit) return hit;
            }
            return null;
        };

        return find(data.tree)?.uid;
    }, name);

    /** Wait for the preview to actually be showing a uid, rather than for a clock. */
    const waitForPreview = async (page: Page, uid: string) => {
        await expect
            .poll(() => page.evaluate((v) => {
                const frame = document.querySelector('.nebula-cms-editor__iframe') as HTMLIFrameElement;

                return !!frame?.contentDocument?.querySelector(`[data-nebula-uid="${v}"]`);
            }, uid), { timeout: 15_000 })
            .toBe(true);
    };

    /**
     * The render is debounced at 400ms and then has to round-trip; give it room to happen.
     *
     * A clock, and only correct where the assertion is that NOTHING happened — you cannot poll for
     * an absence. Where the assertion is that something DID happen, poll for it: see
     * `waitForRebuild` below and the sibling helper's own note about waiting on the preview rather
     * than on a clock.
     */
    const settle = (page: Page) => page.waitForTimeout(2500);

    /**
     * Wait for a marked element to be replaced, rather than for 2500ms and a hope.
     *
     * This is the line that made this file load-flaky. A structural change rebuilds the preview,
     * which is a 400ms debounce plus a server round trip, and under a loaded suite that is more
     * than the clock allowed: the mark was still there when the assertion ran, so "a structural
     * change should rebuild" went red on a rebuild that arrived a second later. Same shape as trap
     * 14, in the one file that already knew better in its neighbouring helper.
     */
    const waitForRebuild = async (page: Page, uid: string) => {
        await expect
            .poll(() => isStillMarked(page, uid), { timeout: 20_000 })
            .toBe(false);
    };

    test('a field edit patches one node and leaves the rest of the document alone', async ({ page }) => {
        await seedTree(page, [
            { type: 'row', name: 'R' },
            { type: 'heading', name: 'H', into: 'R' },
            { type: 'text', name: 'T', into: 'R' },
        ]);
        const rowUid = await uidOf(page, 'R');
        const headingUid = await uidOf(page, 'H');
        await waitForPreview(page, rowUid);
        await waitForPreview(page, headingUid);
        expect(await mark(page, rowUid), 'the row never rendered').toBe(true);
        expect(await mark(page, headingUid), 'the heading never rendered').toBe(true);

        // Change only the text node's data.
        await page.evaluate(() => {
            const host = document.querySelector('[x-data*="nebulaCmsEditor"]');
            const data = (window as any).Alpine.$data(host);
            data.tree[0].children[1].data.text = 'patched copy';
        });

        // Wait for the patch to ARRIVE before asserting what survived it. The clock alone would
        // pass this test on a loaded run by measuring a preview the edit had not reached yet —
        // green, and proving nothing. Then settle, because the second half of the assertion is
        // that nothing FURTHER happened, and an absence cannot be polled for.
        await expect
            .poll(() => page.evaluate(() => {
                const frame = document.querySelector('.nebula-cms-editor__iframe') as HTMLIFrameElement;

                return (frame?.contentDocument?.body?.textContent || '').includes('patched copy');
            }), { timeout: 20_000 })
            .toBe(true);
        await settle(page);

        expect(await isStillMarked(page, rowUid), 'the whole document was rebuilt').toBe(true);
        expect(await isStillMarked(page, headingUid), 'an untouched sibling was replaced').toBe(true);
    });

    test('an edit that changes the shape still rebuilds', async ({ page }) => {
        await seedTree(page, [{ type: 'row', name: 'R' }, { type: 'heading', name: 'H', into: 'R' }]);
        const rowUid = await uidOf(page, 'R');
        await waitForPreview(page, rowUid);
        await mark(page, rowUid);

        // Adding a node changes the shape, which a per-node swap cannot express.
        await page.evaluate(() => {
            const host = document.querySelector('[x-data*="nebulaCmsEditor"]');
            const data = (window as any).Alpine.$data(host);
            data.addToParent('text', data.tree[0]);
        });

        await waitForRebuild(page, rowUid);
    });

    test('the reader keeps their place while editing', async ({ page }) => {
        // Tall on purpose: the point of the test is that an edit near the bottom of a long page
        // does not throw the reader back to the top.
        await seedTree(page, [
            { type: 'row', name: 'R' },
            ...Array.from({ length: 14 }, (_, i) => ({ type: 'heading', name: `F${i}`, into: 'R' })),
            { type: 'text', name: 'T', into: 'R' },
        ]);
        await waitForPreview(page, await uidOf(page, 'T'));

        // Scroll to the middle, not the end: the edit shrinks the document a little, which shifts
        // a position at the bottom by the same amount without any jump. Prove it moved: a fixture
        // too short to scroll would "pass" this test at 0 while proving nothing.
        const scrollTo = await page.evaluate(() => {
            const frame = document.querySelector('.nebula-cms-editor__iframe') as HTMLIFrameElement;
            const el = frame.contentDocument!.scrollingElement as HTMLElement;
            el.scrollTop = Math.max(0, Math.floor((el.scrollHeight - el.clientHeight) / 2));

            return el.scrollTop;
        });
        expect(scrollTo, 'the preview document is too short to scroll — fixture problem').toBeGreaterThan(0);

        await page.evaluate(() => {
            const host = document.querySelector('[x-data*="nebulaCmsEditor"]');
            const data = (window as any).Alpine.$data(host);
            const kids = data.tree[0].children;
            kids[kids.length - 1].data.text = 'still in place';
        });
        await settle(page);

        const after = await page.evaluate(() => {
            const frame = document.querySelector('.nebula-cms-editor__iframe') as HTMLIFrameElement;

            const el = frame.contentDocument!.scrollingElement as HTMLElement;
            return el.scrollTop;
        });
        expect(after, 'the preview jumped').toBe(scrollTo);
    });
});

test.describe('the pickers and the rich-text field', () => {
    /*
     * These are the features the backlog still marks "in-browser check pending". They were built,
     * verified headlessly, and never opened by anything but a person — which is precisely the state
     * that produced the three defects this suite exists for. The markers stay honest until a test
     * touches them, so here are the tests.
     */
    const inspect = async (page: Page, name: string) => {
        await row(page, name).click();
        await expect(page.locator('.nebula-cms-inspector, [class*="inspector"]').first()).toBeVisible();
    };

    test('the widget picker builds a directive in two steps', async ({ page }) => {
        await seedTree(page, [{ type: 'row', name: 'R' }, { type: 'widget', name: 'W', into: 'R' }]);
        await inspect(page, 'W');

        await page.getByRole('button', { name: /select widget|choose widget|widget/i }).first().click();

        // "Insert widget" is both the panel's title and its confirm button, so assert on the
        // panel's own state rather than on words that appear twice.
        await expect
            .poll(() => page.evaluate(() => {
                const host = document.querySelector('[x-data*="nebulaCmsEditor"]');

                return (window as any).Alpine.$data(host).widgetPickerOpen;
            }))
            .toBe(true);

        // Step one lists the widget types Magento actually registers.
        const types = page.locator('.nebula-cms-drawer__pane-list button');
        await expect(types.first()).toBeVisible();
        const count = await types.count();
        expect(count, 'no widget types were offered').toBeGreaterThan(3);

        // Pick the CMS Static Block widget, which every Magento install has.
        await page.getByRole('button', { name: /CMS Static Block/i }).first().click();

        // Step two is the parameter form for that type.
        const step = await page.evaluate(() => {
            const host = document.querySelector('[x-data*="nebulaCmsEditor"]');

            return (window as any).Alpine.$data(host).widgetStep;
        });
        expect(step, 'picking a type did not advance to its parameters').toBe('config');
    });

    test('a wysiwyg field becomes a Quill editor', async ({ page }) => {
        await seedTree(page, [{ type: 'row', name: 'R' }, { type: 'text', name: 'T', into: 'R' }]);
        await inspect(page, 'T');

        // Progressive enhancement: the textarea stays as the bound source of truth, and Quill is
        // mounted beside it. If the bundle were missing, the textarea alone would still work — so
        // the assertion is that the enhancement HAPPENED, not merely that a field exists.
        await expect(page.locator('.ql-editor').first()).toBeVisible();

        await page.locator('.ql-editor').first().click();
        await page.keyboard.type('typed into Quill');

        await expect
            .poll(() => page.evaluate(() => {
                const host = document.querySelector('[x-data*="nebulaCmsEditor"]');
                const data = (window as any).Alpine.$data(host);

                return JSON.stringify(data.tree[0].children[0].data);
            }))
            .toContain('typed into Quill');
    });

    test('the product picker searches and returns a selection', async ({ page }) => {
        await seedTree(page, [{ type: 'row', name: 'R' }, { type: 'product-slider', name: 'PS', into: 'R' }]);
        await inspect(page, 'PS');

        await page.getByRole('button', { name: 'Select products' }).click();

        // Anchored on the picker's own aria-label: a select field elsewhere in the inspector has a
        // "Search options" combobox, and a loose /search/i matches that instead.
        const search = page.getByLabel('Search products');
        await expect(search).toBeVisible();
        await search.fill('bag');

        // Debounced and server-backed, so wait for the state rather than a clock, and assert the
        // search actually returned something rather than merely stopping.
        await expect
            .poll(() => page.evaluate(() => {
                const host = document.querySelector('[x-data*="nebulaCmsEditor"]');
                const data = (window as any).Alpine.$data(host);

                return data.productSearchLoading ? -1 : data.productSearchResults.length;
            }), { timeout: 20_000 })
            .toBeGreaterThan(0);
    });

    test('the product picker narrows by category, not just by text', async ({ page }) => {
        // The facet is the half the backlog still called unchecked, and it is a different question
        // from the search: the search asks the server for a term, the facet asks for a term WITHIN a
        // category, and the second is what a merchant with 187 products actually needs.
        await seedTree(page, [{ type: 'row', name: 'R' }, { type: 'product-slider', name: 'PS', into: 'R' }]);
        await inspect(page, 'PS');
        await page.getByRole('button', { name: 'Select products' }).click();

        await expect
            .poll(() => page.evaluate(() => {
                const host = document.querySelector('[x-data*="nebulaCmsEditor"]');

                return (window as any).Alpine.$data(host).productFacetCategories.length;
            }), { timeout: 20_000 })
            .toBeGreaterThan(0);

        // Compare the SETS, not the counts. Both searches hit the picker's documented 50-row cap,
        // so counting proves nothing — two different 50s look identical to a length check.
        const ids = async (categoryId: string | null) => page.evaluate(async (cat) => {
            const host = document.querySelector('[x-data*="nebulaCmsEditor"]');
            const data = (window as any).Alpine.$data(host);
            data.productSearchQuery = 'b';
            data.productCategoryFilter = cat ?? '';
            await data.runProductSearch();

            return data.productSearchResults.map((p: any) => String(p.id ?? p.sku)).sort();
        }, categoryId);

        const unfiltered = await ids(null);
        expect(unfiltered.length, 'the unfiltered search found nothing to narrow').toBeGreaterThan(0);

        const category = await page.evaluate(() => {
            const host = document.querySelector('[x-data*="nebulaCmsEditor"]');

            return String((window as any).Alpine.$data(host).productFacetCategories[0].id);
        });
        const filtered = await ids(category);

        // A facet that returns the same products is a facet that is not wired into the query.
        expect(filtered, 'picking a category did not change which products came back')
            .not.toEqual(unfiltered);
    });

    test('the category picker offers the store categories', async ({ page }) => {
        await seedTree(page, [{ type: 'row', name: 'R' }, { type: 'category-slider', name: 'CS', into: 'R' }]);
        await inspect(page, 'CS');
        await page.getByRole('button', { name: /select categories/i }).click();

        await expect
            .poll(() => page.evaluate(() => {
                const host = document.querySelector('[x-data*="nebulaCmsEditor"]');

                return (window as any).Alpine.$data(host).categoryPickerOpen;
            }))
            .toBe(true);

        const found = await page.evaluate(async () => {
            const host = document.querySelector('[x-data*="nebulaCmsEditor"]');
            const data = (window as any).Alpine.$data(host);
            data.categorySearchQuery = 'a';
            await data.runCategorySearch();

            return data.categorySearchResults.length;
        });
        expect(found, 'the category search returned nothing').toBeGreaterThan(0);
    });

    /*
     * The conditions rule editor, which the backlog has called "in-browser check pending" since it
     * was built. Exactly one registered widget declares a conditions parameter -- Catalog Products
     * List, whose `condition` param resolves to type `conditions` with a ruleEditorConfig -- so this
     * is the only path that reaches it.
     *
     * The load-bearing part is not that the editor DRAWS. It is that it REGISTERS itself with the
     * CMS editor on mount, because buildWidget() serializes conditions only for params it finds in
     * widgetConditionEditors and silently skips the rest. A registration that fails leaves a widget
     * that builds successfully, renders the whole catalogue, and reports no error anywhere -- the
     * same failure shape the ProductSlider tests were written to catch.
     */
    const openProductsListParams = async (page: Page) => {
        await seedTree(page, [{ type: 'row', name: 'R' }, { type: 'widget', name: 'W', into: 'R' }]);
        await inspect(page, 'W');
        await page.getByRole('button', { name: /select widget|choose widget|widget/i }).first().click();
        await page.getByRole('button', { name: /Catalog Products List/i }).first().click();

        await expect
            .poll(() => page.evaluate(() => {
                const host = document.querySelector('[x-data*="nebulaCmsEditor"]');

                return (window as any).Alpine.$data(host).widgetStep;
            }))
            .toBe('config');
    };

    /**
     * The names of every conditions editor that has registered itself with the CMS editor.
     *
     * Registration happens on $nextTick after the template renders, so reading it straight after
     * widgetStep flips returns nothing. This is a POLL rather than a wait-then-read because "it
     * never registers" and "it registers late" have to fail differently: the first is the defect
     * this covers, the second is just the editor being asynchronous.
     */
    const registeredConditionEditors = (page: Page) => page.evaluate(() => {
        const host = document.querySelector('[x-data*="nebulaCmsEditor"]');
        const editors = (window as any).Alpine.$data(host).widgetConditionEditors || {};

        return Object.keys(editors).filter((k) => typeof editors[k]?.serialize === 'function');
    });

    test('a widget with conditions gets a rule editor, and it registers itself', async ({ page }) => {
        await openProductsListParams(page);

        // Drawn: the mounted editor rather than the "unavailable for this widget" fallback.
        // Asserted on the rule GROUP rather than on the container being non-empty, for two reasons:
        // the container is visible before x-effect has flushed, and renderTree() answers a
        // "Loading conditions..." placeholder until rootNode exists -- so "not empty" would pass on
        // an editor that never finished initialising.
        await expect(page.locator('.nebula-rule-editor .rule-tree-container')).toBeVisible();
        // By its TEXT, not by `.nebula-alert--warning`: the settings panel has a second alert with
        // that class, sitting in the DOM behind an x-show, and toHaveCount counts hidden nodes.
        await expect(page.getByText(/conditions editor is unavailable/i)).toHaveCount(0);
        await expect(page.locator('.nebula-rule-editor .nebula-rule-group').first()).toBeVisible();

        // Registered: without this the rule is silently dropped at build time.
        await expect
            .poll(() => registeredConditionEditors(page), {
                message: 'no conditions editor registered, so buildWidget would skip the rule entirely',
            })
            .toContain('condition');
    });

    test('adding a condition changes what the widget would submit', async ({ page }) => {
        await openProductsListParams(page);
        await expect.poll(() => registeredConditionEditors(page)).toContain('condition');

        const serialized = () => page.evaluate(() => {
            const host = document.querySelector('[x-data*="nebulaCmsEditor"]');
            const editor = (window as any).Alpine.$data(host).widgetConditionEditors.condition;

            return (editor.serialize() || []).map((pair: { name: string }) => pair.name);
        });

        const before = await serialized();
        await page.locator('.nebula-rule-editor [data-action="add-condition"]').first().click();
        const after = await serialized();

        // Compared as NAMES rather than as a count, because the serializer emits several pairs per
        // node and a count would pass on a mutant that emitted the same node twice.
        expect(after.length, 'adding a condition did not reach the serializer').toBeGreaterThan(before.length);
        expect(
            after.some((name) => !before.includes(name)),
            'the rule grew but produced no new parameter, so the editor is drawing and not recording'
        ).toBe(true);
    });
});

test.describe('not losing work', () => {
    test('saves a draft that survives a reload', async ({ page }) => {
        await seedTree(page, [{ type: 'row', name: 'A' }, { type: 'columns', name: 'G' }]);
        const before = (await editorState(page)).shape;

        await page.evaluate(async () => {
            const host = document.querySelector('[x-data*="nebulaCmsEditor"]');
            await (window as any).Alpine.$data(host).save('draft');
        });
        await expect(page.locator('.nebula-toast-message')).toContainText(/draft|saved/i);

        await openEditor(page);
        // Names are the author's, so they have to come back with the tree.
        expect((await editorState(page)).shape).toBe(before);
        expect((await editorState(page)).dirty).toBe(false);
    });

    test('asks before leaving with unsaved changes', async ({ page }) => {
        await seedTree(page, [{ type: 'row', name: 'A' }]);
        expect((await editorState(page)).dirty).toBe(true);

        await page.evaluate(() => {
            const host = document.querySelector('[x-data*="nebulaCmsEditor"]');
            (window as any).Alpine.$data(host).gotoEntity('/nebula-does-not-navigate', 'Another page');
        });

        await expect(page.getByText('Leave without saving?')).toBeVisible();
        await expect(page.getByText('Another page')).toBeVisible();
        // Asked, not obeyed: the editor is still open and the work is still here.
        expect(page.url()).toContain('nebula_cms/editor');
    });

    test('offers work back after the tab is closed without saving', async ({ page }) => {
        await seedTree(page, [{ type: 'row', name: 'RECOVER-ME' }]);
        // The snapshot is debounced by a second, so wait for it to exist rather than for a clock.
        await expect
            .poll(() => page.evaluate(() => Object.keys(window.localStorage).some((k) => k.startsWith('nebulaCmsDraft:'))))
            .toBe(true);

        await openEditor(page); // a reload stands in for the closed tab

        const state = await editorState(page);
        expect(state.recovered, 'no recovery offer after an unsaved reload').toBe(true);
        expect(state.shape, 'the server copy loads first — recovery is offered, never applied')
            .not.toContain('RECOVER-ME');

        await page.getByRole('button', { name: 'Restore it' }).click();
        expect((await editorState(page)).shape).toContain('RECOVER-ME');
    });
});
