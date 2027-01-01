import { test, expect, Locator, Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * The media surface, which had no browser coverage of any kind before 2026-08-12.
 *
 * That absence is why the merge needed a plan. Nebula Pro's Media Manager page and the free Media
 * Gallery were two independent implementations over one backend, 1,250 lines of Alpine between
 * them, and the only way to know whether a behaviour worked was to click it. When the Pro page was
 * deleted and its library behaviour moved into the free component, "did anything get lost" was a
 * question nothing could answer.
 *
 * So every test here is a behaviour that was PORTED, not a behaviour that was invented. If one of
 * these fails, something that used to work in the Pro Media Manager no longer works on the page
 * that replaced it, which is the specific risk the merge carried.
 *
 * Requires the seeded images in `pub/media/wysiwyg` (fixtures/seed.php). Without them the grid,
 * the pager, the selection bar and the detail panel never render, which is most of the surface.
 */

const ROUTE = 'nebulamedia/gallery';

/**
 * The PAGE's browser, not the modal's.
 *
 * There are two `.nebula-media-manager` elements on this page and that is by design: the page
 * instance, and the picker modal that `default.xml` puts on every admin screen. The modal's is
 * inside a closed `<dialog>` so a user never sees it, but it is in the DOM, and an unscoped
 * selector matches both. Every locator below goes through this.
 */
function browser(page: Page) {
    return page.locator('.nebula-media-gallery .nebula-media-manager');
}

async function openMedia(page: Page) {
    await page.goto(adminUrl(ROUTE), { waitUntil: 'domcontentloaded' });
    const media = browser(page);
    await expect(media).toBeVisible();

    // The browser fetches its folder after mount, so the grid is empty for a moment on a page that
    // is working perfectly. Waiting on a tile rather than counting straight away.
    //
    // Thirty seconds rather than the default ten, and the failure says what it saw. This is the
    // line that produced most of this file's load-flakiness: a different test failed on almost
    // every loaded run, each one here, each one reading `element(s) not found` — which is
    // indistinguishable between "the listing is slow because five browsers are on one PHP-FPM",
    // "the index is empty" and "the fetch failed". Waiting longer costs nothing on a fast run and
    // the diagnostic makes the next red readable instead of a guess.
    try {
        await expect(media.locator('.nebula-media-tile').first()).toBeVisible({ timeout: 30_000 });
    } catch (original) {
        throw new Error(
            `the media browser listed no file within 30s.\n${await describeGallery(page)}\n`
            + `${(original as Error).message.split('\n')[0]}`,
        );
    }

    return media;
}

/** What the media page is showing, for a failure that would otherwise say only "not found". */
async function describeGallery(page: Page): Promise<string> {
    return page.evaluate(() => {
        const root = document.querySelector('.nebula-media-gallery .nebula-media-manager');
        if (!root) return 'no .nebula-media-gallery .nebula-media-manager in the DOM at all';
        const text = (sel: string) =>
            (root.querySelector(sel)?.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 160);

        return [
            `tiles: ${root.querySelectorAll('.nebula-media-tile').length}`,
            `notice: ${text('.nebula-media__notice') || '(none)'}`,
            `indexed-at: ${text('.nebula-media__indexed-at') || '(none)'}`,
            `crumbs: ${text('.nebula-media-crumbs') || '(none)'}`,
            `main pane: ${text('.nebula-media-main') || '(empty)'}`,
        ].join('\n');
    }).catch((e) => `could not read the page: ${(e as Error).message}`);
}

/**
 * Serial, and not by preference.
 *
 * The suite runs `fullyParallel`, and these tests share one stored admin session with each other.
 * Magento's WYSIWYG `Storage` keeps a current directory in that session, so two workers browsing
 * different folders at the same time can move each other's listing out from under them: the
 * symptom is an intermittent "no tiles found" in whichever test lost the race, on a page that is
 * working perfectly when run alone.
 *
 * The alternative is a second admin account for this file, which is what the passkey ceremony spec
 * had to do for a different session-sharing reason. Not worth it for eight tests that finish in
 * twenty seconds.
 */
test.describe.configure({ mode: 'serial' });

test.describe('the media browser', () => {
    test('renders the three panes and lists a folder', async ({ page }) => {
        const media = await openMedia(page);

        await expect(media.locator('.nebula-media-sidebar')).toBeVisible();
        await expect(media.locator('.nebula-media-main')).toBeVisible();
        await expect(media.locator('.nebula-media-crumbs')).toBeVisible();

        expect(
            await media.locator('.nebula-media-tile').count(),
            'no images in wysiwyg: run fixtures/seed.php',
        ).toBeGreaterThan(1);
    });

    /**
     * The index has to say how old it is. A listing served from a table looks exactly as
     * authoritative when it is a week stale as when it was rebuilt a second ago, and the merchant
     * has no other way to tell — the files on disk are not what they are reading.
     */
    test('the listing reports when the index was last built', async ({ page }) => {
        const media = await openMedia(page);
        const indexedAt = media.locator('.nebula-media__indexed-at');

        await expect(indexedAt).toBeVisible();
        await expect(indexedAt).toContainText(/Indexed/i);
    });

    /*
        NOT TESTED HERE: that browsing an unchanged folder does not re-read it.

        I wrote that assertion and then deleted it. It passes alone and fails after any test that
        touches the library, because "was this folder rescanned?" is a fact about state SHARED
        between tests — one upload or delete earlier in the file legitimately flips it. A test whose
        result depends on what ran before it is not testing the application.

        The behaviour is real and was verified directly against the model: three folders, two
        browses each, `rescanned` false every time once the directory mtime is recorded. That is
        where the freshness contract belongs, since it is one `stat()` against a stored value and
        has no honest UI expression that is not also a statement about test ordering.
    */

    /**
     * The empty-index notice must NOT be showing on an install that has an index. Asserting the
     * absence is the half worth automating: the notice tells a merchant to run a CLI command, and
     * one that appears over a perfectly good listing sends them to fix something that is not broken.
     * The positive case needs an emptied index, which would mean truncating a table three sessions
     * share, so it stays a unit-level concern.
     */
    test('the empty-index notice stays hidden when the index is populated', async ({ page }) => {
        const media = await openMedia(page);
        await expect(media.locator('.nebula-media-tile').first()).toBeVisible();

        await expect(media.locator('.nebula-media__notice')).toBeHidden();
    });

    /**
     * Move's affordance, asserted at the level that can regress silently.
     *
     * Not a real drag: Playwright can synthesise one, but a passing synthetic drag says little
     * about whether a person can do it, and a failing one usually means the harness moved rather
     * than the app. What CAN regress without anyone noticing is the tile losing `draggable`, since
     * nothing about the page looks different when it does — the tile simply stops picking up.
     */
    test('tiles advertise themselves as draggable', async ({ page }) => {
        const media = await openMedia(page);
        const tile = media.locator('.nebula-media-tile').first();

        await expect(tile).toBeVisible();
        await expect(tile).toHaveAttribute('draggable', 'true');
    });

    /**
     * The destination picker must not offer somewhere the server will refuse.
     *
     * The tree deliberately shows ancestors of the allowed folders so the allowed ones are
     * reachable — the media root above all — and those ancestors accept no writes. The first
     * version of this offered them, and the merchant got "The requested media path is invalid"
     * about a folder the same screen had just drawn them.
     */
    test('the move picker offers only folders that can actually receive files', async ({ page }) => {
        const media = await openMedia(page);
        await expect(media.locator('.nebula-media-tile').first()).toBeVisible();

        // Selecting a file is what reveals the bulk bar the picker lives in.
        await media.locator('.nebula-media-tile__check').first().click();

        const picker = media.locator('.nebula-media-selection__move select');
        await expect(picker).toBeVisible();

        // The destinations come from the folder tree the browser fetches, so the select is present
        // and empty for a moment on a page that is working perfectly — the same shape as the tile
        // grid above it. Reading it once got zero on a loaded run and reported that the picker
        // offers nowhere to move a file, which is a defect this page does not have.
        const destinations = async () => (await picker.locator('option').allTextContents())
            .map((text) => text.replace(/\u00a0/g, '').trim())
            .filter((text) => text !== '' && text !== '…');

        await expect
            .poll(async () => (await destinations()).length, { timeout: 15_000 })
            .toBeGreaterThan(0);

        const offered = await destinations();

        expect(offered.length, 'no destinations offered at all').toBeGreaterThan(0);
        expect(offered, 'the media root is not writable and must not be offered')
            .not.toContain('Media');
        expect(offered, 'wysiwyg is the configured folder and must be offered')
            .toContain('wysiwyg');
    });

    /**
     * Thumbnails must be static media files. They were served by an admin route that resized
     * through `Storage::resizeFile()` on every request, which made a fifty-tile page fifty
     * authenticated round trips into Magento. Nothing in the UI would look wrong if that came
     * back — the tiles would still render — so this asserts the URL shape rather than the picture.
     */
    test('tiles are served as static media files, never through an admin route', async ({ page }) => {
        const media = await openMedia(page);
        await expect(media.locator('.nebula-media-tile').first()).toBeVisible();

        const sources = await media.locator('.nebula-media-tile img').evaluateAll(
            (images) => images.map((image) => (image as HTMLImageElement).getAttribute('src') ?? ''),
        );

        expect(sources.length, 'no tiles to check').toBeGreaterThan(0);

        for (const source of sources) {
            expect(source, 'a tile still resolves through the retired thumbnail route')
                .not.toContain('/browser/thumbnail');
            expect(source, 'a thumbnail is not being served from pub/media').toContain('/media/');
        }
    });

    /**
     * The other half of the same claim: rendered, not merely addressed. A wrong cache path yields a
     * URL of exactly the right shape and a broken image.
     */
    test('every tile image actually decodes', async ({ page }) => {
        const media = await openMedia(page);
        await expect(media.locator('.nebula-media-tile').first()).toBeVisible();

        const broken = await media.locator('.nebula-media-tile img').evaluateAll(
            (images) => images
                .filter((image) => {
                    const img = image as HTMLImageElement;

                    return img.complete && img.naturalWidth === 0;
                })
                .map((image) => (image as HTMLImageElement).getAttribute('src') ?? ''),
        );

        expect(broken, 'these thumbnails resolved to nothing').toEqual([]);
    });

    /**
     * Ported from library.ts. The free picker never sent a search parameter, although the backend
     * had supported one all along.
     */
    test('search narrows the grid and clearing it restores the folder', async ({ page }) => {
        const media = await openMedia(page);
        const before = await media.locator('.nebula-media-tile').count();

        const name = await media.locator('.nebula-media-tile__name').first().innerText();
        const stem = name.replace(/\.[^.]+$/, '').slice(0, 4);

        // THE FIRST ASSERTION HERE USED TO BE `toBeLessThanOrEqual(before)`, WHICH CANNOT FAIL.
        // A search that never ran leaves the count exactly where it was, and "unchanged" satisfies
        // "less than or equal". So the step meant to prove the search narrows the grid passed on
        // every run including the ones where nothing happened, and the NEXT step — which does have
        // a real oracle — took the blame. A detector that cannot go red is not evidence; this file
        // now asserts what narrowing actually means, which is that every tile still showing matches
        // what was typed.
        await media.locator('.nebula-media-search input').fill(stem);
        await expect
            .poll(async () => {
                const names = await media.locator('.nebula-media-tile__name').allTextContents();

                return names.length > 0
                    && names.every((n) => n.toLowerCase().includes(stem.toLowerCase()));
            }, { timeout: 20_000 })
            .toBe(true);

        // Then the empty state, with room for a debounce plus a server round trip under a loaded
        // suite. `x-show="!files.length && !loading"` is false while the fetch is in flight, so ten
        // seconds of "hidden" says the request had not come back, not that the empty state is
        // broken — which is what this read as on two of three full runs.
        await media.locator('.nebula-media-search input').fill('zzz-nothing-matches-this');
        try {
            await expect(media.locator('.nebula-media__empty')).toBeVisible({ timeout: 30_000 });
        } catch (original) {
            throw new Error(
                `the empty-state notice never showed for a search that matches nothing.\n`
                + `${await describeGallery(page)}\n${(original as Error).message.split('\n')[0]}`,
            );
        }

        await media.locator('.nebula-media-search input').fill('');
        await expect
            .poll(async () => media.locator('.nebula-media-tile').count(), { timeout: 20_000 })
            .toBe(before);
    });

    /**
     * The tree used to be flat in the free picker and collapsible in Pro's. The collapsible one
     * won, so the expand state has to actually work.
     */
    test('the folder tree expands and collapses', async ({ page }) => {
        const media = await openMedia(page);

        /*
         * Wait for the tree, not just the grid.
         *
         * `reloadTree()` and `load()` are two independent requests fired together, so a page that
         * has tiles need not yet have folders. Counting rows before the tree lands reads 1 (the
         * root, rendered from the initial state), and "collapsing made it fewer than 1" then fails
         * on a page that is working. This was intermittent, which is the worst kind of green.
         */
        const rows = media.locator('.nebula-media-tree__row');
        await expect.poll(async () => rows.count()).toBeGreaterThan(1);

        const twisty = rows.first().locator('.nebula-media-tree__twisty');
        const expandedRows = await rows.count();
        await twisty.click();
        await expect.poll(async () => rows.count()).toBeLessThan(expandedRows);

        await twisty.click();
        await expect.poll(async () => rows.count()).toBe(expandedRows);
    });

    test('clicking a tile opens the detail panel with size, type and dimensions', async ({ page }) => {
        const media = await openMedia(page);
        await media.locator('.nebula-media-tile').first().click();

        const detail = media.locator('.nebula-media-detail');
        await expect(detail).toBeVisible();

        const values = detail.locator('.nebula-media-meta__value');
        await expect(values).toHaveCount(3);
        for (const value of await values.all()) {
            await expect(value).not.toBeEmpty();
        }
    });

    /**
     * Multi-select and the bulk bar were Pro-only. The bar must key off the bulk set and NOT off
     * the inspected file: conflating the two is how a bulk delete ends up operating on one file,
     * or a single delete on thirty.
     */
    test('multi-select is independent of the inspected file', async ({ page }) => {
        const media = await openMedia(page);

        // Inspecting alone must not raise the bulk bar.
        await media.locator('.nebula-media-tile').first().click();
        await expect(media.locator('.nebula-media-detail')).toBeVisible();
        await expect(media.locator('.nebula-media-selection')).toBeHidden();

        // Checking two raises it, and says two.
        await media.locator('.nebula-media-tile__check').nth(0).click();
        await media.locator('.nebula-media-tile__check').nth(1).click();
        await expect(media.locator('.nebula-media-selection')).toBeVisible();
        await expect(media.locator('.nebula-media-selection__count')).toContainText('2');

        // The detail panel is still on the file it was on.
        await expect(media.locator('.nebula-media-detail')).toBeVisible();

        await media.locator('.nebula-media-selection__actions button', { hasText: 'Clear' }).click();
        await expect(media.locator('.nebula-media-selection')).toBeHidden();
        await expect(media.locator('.nebula-media-detail')).toBeVisible();
    });

    /**
     * The bulk delete and the single delete share one dialog, which has to say which it is about.
     * The old Pro implementation used `window.confirm` with an interpolated count; a dialog that
     * says "1" when it means "one file" was a real finding in the 2026-08-05 audit.
     */
    test('the delete dialog distinguishes one file from a selection', async ({ page }) => {
        const media = await openMedia(page);
        const gallery = page.locator('.nebula-media-gallery');

        await media.locator('.nebula-media-tile').first().hover();
        await media.locator('.nebula-media-tile__delete').first().click();
        const title = gallery.locator('.nebula-modal__title');
        await expect(title).toContainText('Delete image');
        await gallery.locator('button', { hasText: 'Cancel' }).click();

        await media.locator('.nebula-media-tile__check').nth(0).click();
        await media.locator('.nebula-media-tile__check').nth(1).click();
        await media.locator('.nebula-media-selection__actions button', { hasText: 'Delete selected' }).click();
        await expect(title).toContainText('Delete selected images');
    });

    test('copying the URL puts the file URL on the clipboard', async ({ page, context }) => {
        await context.grantPermissions(['clipboard-read', 'clipboard-write']);
        const media = await openMedia(page);
        await media.locator('.nebula-media-tile').first().click();

        const url = await media.locator('#nebula-media-detail-url').inputValue();
        await media.locator('.nebula-media-detail__form button[title="Copy URL"]').click();

        expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(url);
    });

    /**
     * The slots free declares must be real. An empty alias renders nothing, which is correct on a
     * free-only install and would also be what a BROKEN alias renders, so this asserts the
     * mechanism rather than the contents: the container the slot lives in exists and the page did
     * not fall over building it.
     */
    test('the contribution slots exist and are empty without a contributor', async ({ page }) => {
        const media = await openMedia(page);
        await media.locator('.nebula-media-tile').first().click();

        await expect(media.locator('.nebula-media-library__tools')).toBeVisible();
        await expect(media.locator('.nebula-media-preview')).toBeVisible();
        await expect(media.locator('.nebula-media-detail__body')).toBeVisible();

        // No console error while rendering an alias nothing filled.
        const errors: string[] = [];
        page.on('pageerror', (e) => errors.push(e.message));
        await page.reload({ waitUntil: 'domcontentloaded' });
        expect(errors).toEqual([]);
    });
});

/**
 * The fixture's block names its picture while core's usage table stays empty, so only reading the
 * content can stop these.
 */
test.describe('a picture that content still shows', () => {
    async function openUsed(page: Page) {
        const media = await openMedia(page);
        await media.locator('.nebula-media-folder', { hasText: 'nebula-used' }).click();
        const tile = media.locator('.nebula-media-tile');
        await expect(tile).toHaveCount(1);

        return { media, tile };
    }

    async function confirmDelete(page: Page) {
        const gallery = page.locator('.nebula-media-gallery');
        await gallery.getByRole('button', { name: 'Delete', exact: true }).click();
    }

    async function expectRefusal(media: Locator, action: string) {
        const reason = media.getByText(`${action}: still used in`).filter({ visible: true }).first();
        await expect(reason).toContainText('Nebula used picture');
        await expect(media.locator('.nebula-media-tile')).toHaveCount(1);
    }

    test('cannot be deleted', async ({ page }) => {
        const { media, tile } = await openUsed(page);

        await tile.hover();
        await media.locator('.nebula-media-tile__delete').click();
        await confirmDelete(page);

        await expectRefusal(media, 'Cannot delete');
    });

    test('cannot be deleted as part of a selection', async ({ page }) => {
        const { media } = await openUsed(page);

        await media.locator('.nebula-media-tile__check').click();
        await media.locator('.nebula-media-selection__actions button', { hasText: 'Delete selected' }).click();
        await confirmDelete(page);

        await expectRefusal(media, 'Cannot delete');
    });

    test('cannot be moved', async ({ page }) => {
        const { media } = await openUsed(page);

        await media.locator('.nebula-media-tile__check').click();
        const picker = media.locator('.nebula-media-selection__move select');
        const target = picker.locator('option', { hasText: /^\s*wysiwyg\s*$/ });
        await expect(target).toHaveCount(1);
        await picker.selectOption((await target.getAttribute('value')) ?? '');

        await expectRefusal(media, 'Cannot move');
    });
});

test('the page asks for its folder tree and file list once', async ({ page }) => {
    const asked: string[] = [];
    page.on('request', (request) => {
        const endpoint = request.url().match(/nebulamedia\/browser\/(tree|contents)/)?.[1];
        if (endpoint) {
            asked.push(endpoint);
        }
    });

    await openMedia(page);

    expect(asked.sort()).toEqual(['contents', 'tree']);
});
