import { test, expect, Locator, Page } from '@playwright/test';
import { adminUrl } from '../support/env';
import { NebulaGridPage } from '../pages/NebulaGridPage';

/**
 * One render test per admin route a Nebula Pro package adds.
 *
 * Every serious defect in the 2026-08-05 Pro audit was found by a person opening a page: an XSS
 * endpoint, a dead editor route, a metapackage installing a broken editor, a confirmation dialog
 * that read "1". None of them is reachable by a unit test, and all of them die instantly to a test
 * that renders the page.
 *
 * The oracle is deliberately stronger than "the route returned 200". The failure mode this suite
 * exists for is a page that returns 200, shows the whole Nebula chrome (title, breadcrumb, Back
 * and Save buttons) and contains NOTHING: the legacy UI component was suppressed and nothing
 * replaced it. A status assertion passes on that page and a screenshot looks almost right.
 *
 * The element count inside `#container` is what discriminates, and it was measured rather than
 * guessed. On this install:
 *
 *     tax/rate/add                14   <- the known-empty page
 *     admin/dashboard             23   <- legitimately sparse, see below
 *     nebulamedia/gallery        132
 *     nebula_menu/menu/index     221
 *     nebula_menu/menu/new       387
 *     nebula/taxrate/new         595
 *
 * Body text length was tried first and rejected: 628 for the empty page against 748 for the
 * dashboard is not a gap anyone should build a threshold on. An earlier calibration of the element
 * count was also wrong, because it measured `main` and the spec asserts on `#container`; the
 * numbers above are from the selector actually used.
 *
 * The dashboard is deliberately NOT held to that floor. A Pro dashboard belonging to an admin who
 * has placed no widgets renders its documented empty state and is legitimately sparse, so a
 * threshold cannot tell it apart from a dead route. It gets a landmark assertion instead, which is
 * the stronger oracle anyway: the Pro grid is present and says one of the two things it is allowed
 * to say.
 *
 * There is a live negative control at the bottom. `tax/rate/add` is a known-empty page in the FREE
 * package (an open finding, not caused by any Pro package), and the same detector is pointed at it
 * and required to fire. Without that, a detector that had quietly stopped discriminating would
 * report every page as healthy for ever.
 */

/**
 * Measured floor. When it was calibrated, `tax/rate/add` — then the known-empty page — rendered 14
 * elements inside `#container` and the sparsest page held to this floor rendered 132. 30 sits well
 * clear of both.
 *
 * `tax/rate/add` renders 376 now; the gap was closed on 2026-08-21. The floor is unchanged, and
 * the control below no longer depends on any route being broken.
 */
const EMPTY_PAGE_ELEMENTS = 30;

interface RenderResult {
    status: number;
    bodyText: string;
    contentElements: number;
    errors: string[];
}

async function render(page: Page, route: string): Promise<RenderResult> {
    const errors: string[] = [];
    page.on('pageerror', (e) => errors.push(e.message));

    const response = await page.goto(adminUrl(route), { waitUntil: 'domcontentloaded' });
    // Nebula pages mount Alpine after DOMContentLoaded; give the shell a beat to render.
    await page.waitForTimeout(1200);

    return {
        status: response?.status() ?? 0,
        bodyText: await page.locator('body').innerText({ timeout: 5000 }).catch(() => ''),
        contentElements: await countContent(page),
        errors,
    };
}

/**
 * The oracle's one measurement, on its own so the control below can ask it of a DOM it controls.
 *
 * It used to be inline in `render()`, which meant the only way to prove it discriminates was to
 * find a genuinely empty route and point it there. That worked while one existed. See the control.
 */
async function countContent(page: Page): Promise<number> {
    return page.evaluate(() => {
        const main = document.querySelector('#container') || document.body;
        return main.querySelectorAll('*').length;
    });
}

/**
 * Resolves the editor route of a CMS page that exists on this install, from the CMS pages grid.
 *
 * @param page The Playwright page.
 * @returns The Nebula CMS editor route for the first listed page.
 */
async function cmsPageEditorRoute(page: Page): Promise<string> {
    await new NebulaGridPage(page).goto('cms/page/');
    const href = await page.locator('a[href*="cms/page/edit/page_id/"]').first().getAttribute('href');
    const id = href?.match(/page_id\/(\d+)/)?.[1];
    expect(id, 'the CMS pages grid lists a page to open in the editor').toBeTruthy();

    return `nebula_cms/editor/index/type/cms_page/id/${id}`;
}

/** Assertions every Pro admin page owes regardless of what it renders. */
function expectHealthy(result: RenderResult, route: string): void {
    expect(result.status, `${route} did not return 200`).toBe(200);
    expect(
        result.errors,
        `Uncaught JS errors on ${route}:\n${result.errors.join('\n')}`,
    ).toHaveLength(0);
    expect(result.bodyText, `${route} rendered a Magento exception`).not.toMatch(
        /There has been an error processing your request|Exception printing is disabled/i,
    );
}

/** The assertion the audit's dead-route defects would have failed. */
function expectNotAnEmptyShell(result: RenderResult, route: string): void {
    expect(
        result.contentElements,
        `${route} rendered ${result.contentElements} elements inside #container, which is chrome `
        + `and nothing else — 200, full Nebula shell, no content. That was tax/rate/add until `
        + `2026-08-21, and it is the shape the whole suite exists to catch.`,
    ).toBeGreaterThan(EMPTY_PAGE_ELEMENTS);
}

/**
 * The page heading.
 *
 * Nebula FORM pages currently render two visible `h1` elements: Magento's `.page-title` and
 * Nebula's own, roughly 75px apart, and on `nebula/taxrate/new` they do not even agree
 * ("New Tax Rate" against "Add New Tax Rate"). menu-manager's grid adds a third variant reading
 * "Menu Manager" while the page title says "Menus". Those are markup defects recorded for phase 3.
 *
 * Until they are settled an unscoped getByRole('heading') is ambiguous on exactly the pages this
 * suite most needs to assert, and `#container h1` misses the pages whose only heading sits outside
 * it, so the first heading in the page body is what is addressed.
 */
function pageHeading(page: Page) {
    return page.locator('main h1').first();
}

/**
 * Every form control on the page that has no accessible name, as `tag#id.class` strings.
 *
 * This is the runtime half of `scripts/check_form_labels.py`. The script reads templates and can
 * only see whether an id and a `for` both EXIST; in an Alpine field loop both are expressions and
 * whether they meet is decided at render. `element.labels` is the browser's own answer to that
 * question, so this is where a `for` pointing at the wrong id is caught.
 *
 * Hidden and button-like inputs are excluded for the same reason the script excludes them: a
 * hidden field has nothing to label and the rest carry their own text.
 *
 * Takes a locator rather than a selector so callers can hand it the panel they already have. An
 * earlier version took a CSS string and a caller passed a class that does not exist, which threw
 * away the whole assertion silently: `querySelectorAll` on nothing is an empty list, and an empty
 * list of unnamed controls reads exactly like success.
 *
 * Callers now scope to a panel only where that is what they mean to assert about. The free theme
 * itself was swept on 2026-08-11, so the admin chrome around a Pro page is clean too and a
 * document-wide assertion is finally meaningful rather than someone else's red.
 */
async function unnamedControls(scope: Locator): Promise<string[]> {
    return scope.evaluate((root) => {
        const skip = new Set(['hidden', 'submit', 'button', 'reset', 'image']);

        return Array.from(root.querySelectorAll('input, select, textarea'))
            .filter((el) => !skip.has((el as HTMLInputElement).type))
            .filter((el) => {
                const field = el as HTMLInputElement;
                if (field.labels && field.labels.length > 0) { return false; }
                if (field.getAttribute('aria-label')?.trim()) { return false; }
                const by = field.getAttribute('aria-labelledby');

                return !(by && by.split(/\s+/).some((id) => document.getElementById(id)));
            })
            .map((el) => `${el.tagName.toLowerCase()}#${el.id || '-'}.${(el.className || '-').toString().split(' ')[0]}`);
    });
}

/**
 * The media surface is the FREE package's page now, and Nebula Pro contributes into it.
 *
 * These tests used to point at `nebulaimage/manager/index`, a second page this module shipped
 * over the same eight free endpoints. It is a redirect for one minor version and then gone. What
 * they still prove is the half that matters here: with Pro installed, the free page carries Pro's
 * slots.
 */
test.describe('Nebula Image: capabilities on the free media page', () => {
    test('nebulamedia/gallery renders the browser, not just the shell', async ({ page }) => {
        const route = 'nebulamedia/gallery';
        const result = await render(page, route);

        expectHealthy(result, route);
        expectNotAnEmptyShell(result, route);
        await expect(page).toHaveTitle(/Media/);
    });

    /**
     * The old route stays reachable for one minor version, because bookmarks and saved links
     * point at it. A 404 here is a support ticket; a silent 302 is a confused admin, which is why
     * the controller also posts a notice.
     */
    test('the old Media Manager route redirects to the merged page', async ({ page }) => {
        await render(page, 'nebulaimage/manager/index');

        expect(page.url()).toContain('nebulamedia/gallery');
    });

    /**
     * The one thing that can silently not work after the split: the capability bundle is emitted
     * by this module's own layout file, and if that file is missing or the script does not run
     * before Alpine starts, `nebulaMediaFocal` is registered by nobody and the panel is inert on
     * FIRST load while working fine after a refresh.
     */
    test('the focal panel is live on first load, not after a refresh', async ({ page }) => {
        await render(page, 'nebulamedia/gallery');

        const media = page.locator('.nebula-media-gallery .nebula-media-manager');
        await media.locator('.nebula-media-tile').first().click();
        await expect(media.locator('.nebula-media-detail')).toBeVisible();

        const focal = media.locator('.nebula-media-focal__controls');
        await expect(focal, 'Pro did not fill free detail_panels slot').toBeVisible();

        // An unregistered x-data leaves the element in the DOM but dead, so presence is not
        // enough: press the toggle and require the state to change.
        const toggle = focal.locator('button').first();
        await toggle.click();
        await expect(toggle).toHaveClass(/is-on/);

        /*
         * And require the OTHER island to have heard, by placing a point for real.
         *
         * "The panel renders and the button lights up" is exactly what passed while the feature
         * was broken. Focal renders in two slots, so it is two Alpine components: with the mode on
         * the component rather than in a shared store, this button relabelled itself and the
         * overlay never knew, so clicking the image did nothing for ever. Then, once that was
         * fixed, the overlay had no CSS at all, collapsed to 0x0, and every placement divided by a
         * zero width and saved NaN. Neither failure logged anything.
         *
         * So: click the overlay off-centre and require a marker at roughly where it was clicked.
         */
        const surface = media.locator('.nebula-media-focal__surface');
        const box = await surface.boundingBox();
        expect(box, 'the focal overlay has no box, so it cannot measure a click').not.toBeNull();
        expect(box!.width, 'the focal overlay collapsed to zero width').toBeGreaterThan(50);

        await surface.click({ position: { x: box!.width * 0.6, y: box!.height * 0.4 } });

        const marker = media.locator('.nebula-media-focal__marker');
        await expect(marker).toBeVisible();

        const placed = await marker.getAttribute('style');
        expect(placed, 'the marker was placed at NaN, so the click measured a zero-sized element')
            .not.toContain('NaN');
        expect(placed).toMatch(/left:\s*6[01](\.\d+)?%/);
    });

    /**
     * Chrome DevTools reported "No label associated with a form field" across the estate, and this
     * package was one of the first swept. The static scan proves the markup carries an id or an
     * aria-label; only the rendered page proves a label actually RESOLVES to the control, which is
     * the half that a typo in a computed id would slip through.
     *
     * The manager is a good place to hold the line: its controls are a mix of the two answers, an
     * aria-label on the inline forms that appear in place of something else, and a plain `for` on
     * the detail panel where the field has room for a visible label.
     */
    test('every control in the browser has a name the browser agrees with', async ({ page }) => {
        const route = 'nebulamedia/gallery';
        expectHealthy(await render(page, route), route);

        // The detail panel is where the two labelled fields live and it is not in the DOM until a
        // file is selected. Without this click the assertion below covers only the toolbar, and it
        // said "every control" while measuring half of them: two mutations that broke the detail
        // labels both survived until the panel was opened.
        const media = page.locator('.nebula-media-gallery .nebula-media-manager');
        await media.locator('.nebula-media-tile').first().click();
        await expect(media.locator('.nebula-media-detail')).toBeVisible();

        // Same for the two inline forms, which replace a tree row and the toolbar respectively.
        await media.locator('.nebula-media-tree__head .nebula-media__icon-btn').click();
        await expect(media.locator('.nebula-media-tree__new input')).toBeVisible();

        const controls = await media.locator('input, select').count();
        expect(controls, 'no controls found, so this test would pass on an empty page')
            .toBeGreaterThan(4);

        // The whole document, not just the manager: the free theme's chrome around it is clean
        // now, so anything unnamed on this page is a real regression wherever it came from.
        expect(await unnamedControls(page.locator('body'))).toEqual([]);
    });
});

test.describe('Nebula Menu Manager', () => {
    test('nebula_menu/menu/index renders the menu grid', async ({ page }) => {
        const route = 'nebula_menu/menu/index';
        const result = await render(page, route);

        expectHealthy(result, route);
        expectNotAnEmptyShell(result, route);
        await expect(page).toHaveTitle(/Menus/);
    });

    /**
     * The tab strip uses the theme's own component rather than buttons dressed up as tabs.
     *
     * D37's first converted surface. The oracle is the COMPUTED active border, not the class
     * attribute: `.nebula-tab.is-active` present but matching no rule is precisely the failure this
     * package shipped with elsewhere, and toHaveClass cannot tell the two apart.
     */
    test('the listing tabs are the theme component, and switch', async ({ page }) => {
        const route = 'nebula_menu/menu/index';
        const result = await render(page, route);
        expectHealthy(result, route);

        const tabs = page.locator('.nebula-tabs .nebula-tab');
        await expect(tabs).toHaveCount(2);

        const active = page.locator('.nebula-tab.is-active');
        await expect(active).toContainText('Menus');

        const border = await active.evaluate((el) => getComputedStyle(el).borderBottomColor);
        expect(border, 'the active tab has no underline, so .nebula-tab matched no rule')
            .not.toBe('rgba(0, 0, 0, 0)');

        await page.locator('.nebula-tab', { hasText: 'Setup' }).click();
        await page.waitForTimeout(400);
        await expect(page.locator('.nebula-tab.is-active')).toContainText('Setup');
    });

    /**
     * The setup wizard uses the theme's form controls, not a hand-rolled copy of them.
     *
     * D37's second converted surface. Asserted on computed values, because the old markup spelled
     * `.nebula-control` out by hand three times and slightly differently each time: it LOOKED
     * nearly right, which is exactly why a class-name assertion would not have caught it. The
     * select is the sharpest case, since its chevron arrives only from `select.nebula-control` and
     * was simply missing before.
     */
    test('the setup wizard uses the theme form controls', async ({ page }) => {
        const route = 'nebula_menu/menu/index';
        await render(page, route);
        await page.locator('.nebula-tab', { hasText: 'Setup' }).click();
        await page.waitForTimeout(500);

        const control = await page.locator('#menu_title').evaluate((el) => {
            const s = getComputedStyle(el);
            return { height: s.height, border: s.borderTopWidth };
        });
        expect(control.height, 'the input is not the theme control height').toBe('38px');
        expect(control.border).not.toBe('0px');

        const chevron = await page.locator('#max_depth')
            .evaluate((el) => getComputedStyle(el).backgroundImage);
        expect(chevron, 'the select lost the theme chevron, so select.nebula-control did not apply')
            .toContain('svg');

        // Choosing a tile marks it and reveals the panel it gates.
        await page.locator('.nebula-menu-wizard__choice', { hasText: 'Import from Categories' }).click();
        await page.waitForTimeout(400);
        await expect(page.locator('.nebula-menu-wizard__options')).toBeVisible();
        await expect(
            page.locator('.nebula-menu-wizard__choice.is-selected .nebula-menu-wizard__choice-title'),
        ).toContainText('Import from Categories');
    });

    test('nebula_menu/menu/new renders the builder form with editable fields', async ({ page }) => {
        const route = 'nebula_menu/menu/new';
        const result = await render(page, route);

        expectHealthy(result, route);
        expectNotAnEmptyShell(result, route);
        await expect(page).toHaveTitle(/New Menu/);

        // The specific thing a suppressed-UI-component page would lack: somewhere to type.
        expect(
            await page.locator('#container input, #container select, #container textarea').count(),
            'The new-menu form rendered no editable fields.',
        ).toBeGreaterThan(0);
    });

    /**
     * The builder toolbar uses the theme's compact button, not a hand-copied lookalike.
     *
     * D37's third converted surface. The eight buttons above the tree were eight copies of one
     * twelve-utility string, and they had already drifted: the six type buttons were `px-2.5 py-1`
     * and Expand/Collapse were `px-3 py-1.5`, so one row held two different button heights.
     *
     * The oracle is that all eight now measure the SAME height, and that it is the theme's 28px
     * `--xs` and not the 38px base. Asserting on class names would pass against markup where
     * `.nebula-btn--xs` matched no rule at all, which is the failure this package is most exposed
     * to: it is not in the free stylesheet's `@source` list, so a class that only LOOKS right is a
     * class that renders wrong.
     */
    test('the builder toolbar buttons are the theme compact button', async ({ page }) => {
        const route = 'nebula_menu/menu/new';
        await render(page, route);

        const buttons = page.locator('.nebula-menu-builder__toolbar .nebula-btn--xs');
        // Six type buttons plus Expand/Collapse. The latter two are in the DOM but hidden by
        // `x-show` until the menu has items; they are still measurable, and they are the pair that
        // had drifted, so they belong in the comparison rather than being filtered out of it.
        await expect(buttons).toHaveCount(8);

        const heights = await buttons.evaluateAll(
            (els) => els.map((el) => getComputedStyle(el).height),
        );
        expect(new Set(heights).size, `the toolbar holds mixed button heights: ${heights.join(', ')}`)
            .toBe(1);
        expect(heights[0], '.nebula-btn--xs matched no rule, so the button fell back to a raw button')
            .toBe('28px');

        // The primary Add button is deliberately the full-size one, so the row is not uniform by
        // accident: the assertion above would also pass if every button were 38px.
        const add = await page.locator('.nebula-menu-builder__toolbar .nebula-btn--soft')
            .evaluate((el) => getComputedStyle(el).height);
        expect(add, 'the Add Root Item button is not the full-size theme button').toBe('38px');

        // Icons are sized by the stylesheet now, not by an h-3.5 on every svg.
        const icon = await buttons.first().locator('svg')
            .evaluate((el) => getComputedStyle(el).width);
        expect(icon, 'the toolbar icon has no size, so the svg sizing rule did not apply')
            .toBe('14px');
    });

    /**
     * The builder's item modal uses the theme's overlay and form components.
     *
     * D37's third surface, second half. Eleven controls in this modal were eleven hand-written
     * copies of `.nebula-control`, and the five searchable pickers were five copies of one
     * dropdown. The measurements below are what tells a real conversion from a rename: control
     * height and the panel surface come only from theme rules, and the category picker's squared
     * bottom corners come only from `--attached`, which is the modifier that replaced the twelfth,
     * hand-varied control string.
     *
     * The modal is opened rather than inspected in the DOM because every part of it is behind
     * `x-show`, and a hidden element reports no computed geometry worth asserting on.
     */
    /**
     * Backlog item 8's runtime half for this package. The nine fields in the item modal each had a
     * `<label>` sitting above them that named nothing: clicking "Type" or "URL" focused no field
     * and a screen reader read the two as unrelated.
     *
     * Every type of item is walked, not just the one the modal opens on, because the fields are
     * `x-show`n per type and only the visible ones are in play. The dynamic-category type is the
     * one that matters most: its filter rows are an x-for, so their ids are computed from the row
     * key and a wrong key would name the previous row's field.
     */
    test('every field in the item modal has a name the browser agrees with', async ({ page }) => {
        await render(page, 'nebula_menu/menu/new');
        await page.locator('.nebula-btn--soft', { hasText: 'Add Root Item' }).click();

        const modal = '.nebula-menu-modal:not(.nebula-menu-modal--confirm) .nebula-menu-modal__body';
        await expect(page.locator(modal)).toBeVisible();

        for (const type of ['custom_url', 'cms_page', 'category', 'static_block', 'dynamic_category']) {
            await page.selectOption(`${modal} select.nebula-control`, type);
            await expect(page.locator(modal)).toBeVisible();

            expect(await unnamedControls(page.locator(modal)), `unnamed control with type=${type}`).toEqual([]);
        }

        // A dynamic category adds a filter row, and its two fields are the computed-id pair.
        await page.locator(`${modal} .nebula-btn`, { hasText: 'Add Filter' }).first().click();
        await expect(page.locator(`${modal} .nebula-menu-filters__card`).first()).toBeVisible();

        // More than one row on purpose. One row cannot tell a per-row id apart from a constant,
        // and a constant would give both rows the same id, which is what a wrong key looks like.
        const rows = await page.locator(`${modal} .nebula-menu-filters__card`).count();
        expect(rows).toBeGreaterThan(1);

        const ids = await page.locator(`${modal} .nebula-menu-filters__grid input`)
            .evaluateAll((els) => els.map((el) => el.id));
        expect(new Set(ids).size, 'two filter rows share an id, so one label names the other row')
            .toBe(ids.length);
        expect(await unnamedControls(page.locator(modal))).toEqual([]);
    });

    test('the builder item modal uses the theme overlay and controls', async ({ page }) => {
        await render(page, 'nebula_menu/menu/new');
        await page.locator('.nebula-btn--soft', { hasText: 'Add Root Item' }).click();
        // Scoped past the delete-confirmation overlay, which wears the same panel class.
        await expect(
            page.locator('.nebula-menu-modal:not(.nebula-menu-modal--confirm) .nebula-menu-modal__panel'),
        ).toBeVisible();

        // Every text input and select in the modal is the theme's control.
        //
        // The locator is every visible input and select, NOT every `.nebula-control`. Asking only
        // about elements that already carry the class cannot see a control that LEFT the component:
        // a field reverted to its old utility string simply drops out of the set, and what remains
        // is still perfectly uniform. That exact mutation survived the first version of this test.
        const controls = await page
            .locator('.nebula-menu-modal__body input[type="text"]:visible, .nebula-menu-modal__body select:visible')
            .evaluateAll((els) => els.map((el) => ({
                themed: el.classList.contains('nebula-control'),
                height: getComputedStyle(el).height,
            })));

        expect(controls.length, 'the modal rendered no controls').toBeGreaterThan(2);
        expect(
            controls.filter((c) => !c.themed).length,
            'a field in the modal is not .nebula-control',
        ).toBe(0);

        const heights = controls.map((c) => c.height);
        expect(new Set(heights).size, `mixed control heights: ${heights.join(', ')}`).toBe(1);
        expect(heights[0], '.nebula-control matched no rule in this package').toBe('38px');

        // The footer is the theme's, and Apply is the primary action rather than a blue rectangle.
        // Scoped to this modal: the page also carries the theme's image picker and confirm dialog,
        // which use the same footer and the same primary button.
        const apply = page.locator(
            '.nebula-menu-modal:not(.nebula-menu-modal--confirm) .nebula-modal__footer .nebula-btn--primary',
        );
        await expect(apply).toHaveText(/Apply/);
        const applyBg = await apply.evaluate((el) => getComputedStyle(el).backgroundColor);
        expect(applyBg, 'the Apply button has no fill, so .nebula-btn--primary did not apply')
            .not.toBe('rgba(0, 0, 0, 0)');

        // The category picker attaches its panel to its input: squared corners between the two,
        // and no top border on the panel. Both come only from `--attached`.
        await page.selectOption('.nebula-menu-modal__body select.nebula-control', 'category');
        const input = page.locator('.nebula-menu-picker--attached input.nebula-control');
        await input.click();

        const panel = page.locator('.nebula-menu-picker--attached .nebula-menu-picker__panel');
        await expect(panel).toBeVisible();

        const joint = await panel.evaluate((el) => {
            const s = getComputedStyle(el);
            return { top: s.borderTopWidth, radius: s.borderTopLeftRadius, gap: s.marginTop };
        });
        expect(joint.top, 'the attached panel doubles the input border').toBe('0px');
        expect(joint.radius, 'the attached panel is still rounded against its input').toBe('0px');
        expect(joint.gap, 'the attached panel floats away from its input').toBe('0px');

        expect(
            await input.evaluate((el) => getComputedStyle(el).borderBottomLeftRadius),
            'the open input keeps its bottom radius, so `is-open` matched no rule',
        ).toBe('0px');

        // A result row is the picker's own component, not a bare button.
        const option = panel.locator('.nebula-menu-picker__option').first();
        await expect(option).toBeVisible();
        expect(
            await option.evaluate((el) => getComputedStyle(el).textAlign),
            'the picker option is not left-aligned, so .nebula-menu-picker__option matched no rule',
        ).toBe('left');
    });

    /**
     * The builder's tree rows are styled by the module's own stylesheet.
     *
     * D37's third surface, last slice, and the one that most needed a test. These rows are built as
     * HTML strings inside menu-builder.js, so nothing scans them: a class that stopped being
     * emitted would fail silently, with no template to grep and no build step to complain. The only
     * way to know they are styled is to build a tree and measure one.
     *
     * Two items, because a single root exercises neither the indent nor the disclosure arrow, and
     * those are the two things a tree has that a list does not.
     */
    test('the builder tree rows are styled by the package', async ({ page }) => {
        await render(page, 'nebula_menu/menu/new');

        const addItem = async (opener: string, label: string, url: string) => {
            await page.locator(opener).click();
            const body = page.locator('.nebula-menu-modal__body');
            await body.locator('input.nebula-control').first().fill(label);
            await body.locator('input.nebula-control').nth(1).fill(url);
            await page.locator(
                '.nebula-menu-modal:not(.nebula-menu-modal--confirm) .nebula-btn--primary',
            ).click();
            // Matched on the label element, not the row: every row's Add Child button also
            // contains the word "Child".
            await expect(
                page.locator('.nebula-menu-row__label').filter({ hasText: new RegExp(`^${label}$`) }),
            ).toBeVisible();
        };

        await addItem('.nebula-btn--soft:has-text("Add Root Item")', 'Parent', '/parent');
        await addItem('.nebula-menu-row__actions button:has-text("Add Child")', 'Child', '/child');

        // The row is a card: it has an edge and a fill of its own, both from the module stylesheet.
        const row = await page.locator('.nebula-menu-row').first().evaluate((el) => {
            const s = getComputedStyle(el);
            return { border: s.borderTopWidth, bg: s.backgroundColor, display: s.display };
        });
        expect(row.display, '.nebula-menu-row matched no rule').toBe('flex');
        expect(row.border, 'the tree row has no edge').not.toBe('0px');
        expect(row.bg, 'the tree row has no fill, so it dissolves into the dropzone')
            .not.toBe('rgba(0, 0, 0, 0)');

        // The two pills differ by fill, not by shape: type is an outline, depth is filled.
        const badges = page.locator('.nebula-menu-row').first().locator('.nebula-menu-badge');
        await expect(badges).toHaveCount(2);
        const fills = await badges.evaluateAll(
            (els) => els.map((el) => getComputedStyle(el).backgroundColor),
        );
        expect(fills[0], 'the type and depth pills are indistinguishable').not.toBe(fills[1]);

        // The child sits in an indented branch, not flush under its parent.
        const branch = page.locator('.nebula-menu-branch').first();
        const indent = await branch.evaluate((el) => parseFloat(getComputedStyle(el).marginLeft));
        expect(indent, 'the child branch is not indented, so the tree reads as a flat list')
            .toBeGreaterThan(0);

        // The disclosure arrow collapses the branch. `is-collapsed` replaced Tailwind's `hidden`,
        // which this package was never scanned for.
        await page.locator('.nebula-menu-row__toggle').first().click();
        await expect(branch).toBeHidden();
    });

    /**
     * The setup wizard redirects onto the listing's setup tab rather than rendering its own page.
     * Asserting the destination is the point: a redirect that silently landed somewhere else would
     * still return 200 and still show a Nebula page.
     */
    test('nebula_menu/config/index lands on the setup tab', async ({ page }) => {
        const route = 'nebula_menu/config/index';
        const result = await render(page, route);

        expectHealthy(result, route);
        expectNotAnEmptyShell(result, route);
        await expect(page).toHaveURL(/nebula_menu\/menu\/index\/tab\/setup/);
    });
});

test.describe('Nebula Image: the media library, styled by its own package', () => {
    /**
     * D37 for module-nebula-image. Until 2026-08-07 this package had no stylesheet: two templates,
     * 222 distinct classes, all of them raw Tailwind utilities that rendered only because the free
     * package's `app.css` scanned this repo. That scan is gone.
     *
     * The library needs images to test at all, which is why `fixtures/seed.php` now writes two into
     * `pub/media/wysiwyg`. Without them the grid, the selection controls and the detail panel never
     * render, and that is most of the package's markup.
     *
     * Everything below is measured rather than named. A package that is no longer scanned has no
     * fallback: a class that matches no rule renders as nothing at all.
     */
    test('the media surface is a three-pane shell with card tiles', async ({ page }) => {
        await render(page, 'nebulamedia/gallery');

        // The shell is a fixed-height flex row, so each pane scrolls and the page does not.
        const shell = await page.locator('.nebula-media-gallery .nebula-media-manager').evaluate((el) => {
            const s = getComputedStyle(el);
            return { display: s.display, direction: s.flexDirection, height: el.getBoundingClientRect().height };
        });
        expect(shell.display, '.nebula-media-manager matched no rule').toBe('flex');
        expect(shell.direction).toBe('row');
        expect(shell.height, 'the shell has no height, so its panes cannot scroll independently')
            .toBeGreaterThan(300);

        // Seeded by fixtures/seed.php. A zero here means the fixture did not run, and every
        // assertion below it would pass vacuously. Waited for rather than counted straight away:
        // the library fetches its files after mount, so the grid is empty for a moment on a page
        // that is working perfectly.
        const tiles = page.locator('.nebula-media-gallery .nebula-media-tile');
        await expect(tiles.first()).toBeVisible();
        expect(await tiles.count(), 'no images in wysiwyg: run fixtures/seed.php').toBeGreaterThan(1);

        // A tile is a card with a 4:3 thumbnail well.
        const tile = await tiles.first().evaluate((el) => {
            const s = getComputedStyle(el);
            const frame = el.querySelector('.nebula-media-tile__frame')!.getBoundingClientRect();
            return {
                border: s.borderTopWidth,
                radius: s.borderTopLeftRadius,
                ratio: frame.width / frame.height,
            };
        });
        expect(tile.border, 'the tile has no edge').not.toBe('0px');
        expect(tile.radius, 'the tile is not rounded, so .nebula-media-tile matched no rule').not.toBe('0px');
        expect(tile.ratio, 'the thumbnail well is not 4:3').toBeCloseTo(4 / 3, 1);

        // Selecting a file marks its tile and opens the detail panel at its own width.
        await tiles.first().click();
        const detail = page.locator('.nebula-media-gallery .nebula-media-detail');
        await expect(detail).toBeVisible();
        expect(
            await detail.evaluate((el) => el.getBoundingClientRect().width),
            'the detail panel has no width of its own',
        ).toBe(320);

        const selected = await tiles.first().evaluate((el) => getComputedStyle(el).borderTopColor);
        const unselected = await tiles.nth(1).evaluate((el) => getComputedStyle(el).borderTopColor);
        expect(selected, 'the selected tile looks the same as an unselected one').not.toBe(unselected);
    });

    /**
     * The editor is a `<dialog>` that every admin page loads, so it is the one surface here that
     * can break on a page that has nothing to do with images.
     */
    test('the image editor opens as the theme modal', async ({ page }) => {
        await render(page, 'nebulamedia/gallery');
        await page.locator('.nebula-media-gallery .nebula-media-tile').first().click();
        await page.locator('.nebula-media-gallery .nebula-media-library__tools button', { hasText: 'Edit image' }).click();

        const dialog = page.locator('.nebula-image-editor__dialog');
        await expect(dialog).toBeVisible();
        expect(
            await dialog.evaluate((el) => (el as HTMLDialogElement).open),
            'the dialog is not open, so showModal() did not run',
        ).toBe(true);

        // The panel is a flex column: fixed head, scrolling middle, fixed footer.
        const panel = await page.locator('.nebula-image-editor__panel').evaluate((el) => {
            const s = getComputedStyle(el);
            return { display: s.display, direction: s.flexDirection, background: s.backgroundColor };
        });
        expect(panel.display, '.nebula-image-editor__panel matched no rule').toBe('flex');
        expect(panel.direction).toBe('column');
        expect(panel.background, 'the panel has no surface, so .nebula-modal--frame did not apply')
            .not.toBe('rgba(0, 0, 0, 0)');

        // The four transform buttons are the theme's, and all one height. Scoped past
        // `--compact`, the aspect-ratio row, which is deliberately the smaller button: it qualifies
        // the Crop toggle rather than standing beside these as an equal.
        const heights = await page
            .locator('.nebula-image-editor__quad:not(.nebula-image-editor__quad--compact) .nebula-btn')
            .evaluateAll((els) => els.map((el) => getComputedStyle(el).height));
        expect(heights.length).toBe(4);
        expect(new Set(heights).size, `mixed button heights: ${heights.join(', ')}`).toBe(1);
        expect(heights[0], 'the transform buttons are not the theme button height').toBe('38px');

        const compact = await page.locator('.nebula-image-editor__quad--compact .nebula-btn')
            .evaluateAll((els) => els.map((el) => getComputedStyle(el).height));
        expect(new Set(compact).size, `mixed preset heights: ${compact.join(', ')}`).toBe(1);
        expect(compact[0], 'the aspect presets are not the compact button').toBe('28px');

        // Crop mode is a toggle wearing the theme button, and `is-on-solid` is what says it is on.
        //
        // Measured against the primary rather than merely "different from off": the first version
        // of this assertion compared the two and passed while the button was only showing
        // `.nebula-btn--ghost:hover`, because the pointer was still resting on it. Hover and a
        // two-class `is-on-solid` had the same specificity, so which one won came down to
        // stylesheet order between two modules.
        const crop = page.locator('.nebula-image-editor__crop-row .nebula-media-toggle');
        await crop.click();
        await expect(crop).toHaveClass(/is-on-solid/);

        const primary = await page.evaluate(() =>
            getComputedStyle(document.documentElement).getPropertyValue('--nebula-primary').trim());
        const asRgb = await page.evaluate((hex) => {
            const probe = document.createElement('span');
            probe.style.color = hex;
            document.body.appendChild(probe);
            const value = getComputedStyle(probe).color;
            probe.remove();
            return value;
        }, primary);
        await expect
            .poll(() => crop.evaluate((el) => getComputedStyle(el).backgroundColor),
                { message: 'the crop toggle is not filled with the primary when on' })
            .toBe(asRgb);
    });
});

test.describe('Nebula Translate: the slide-over', () => {
    let EDITOR = '';

    test.beforeEach(async ({ page }) => {
        EDITOR = await cmsPageEditorRoute(page);
    });

    /**
     * D37 for module-nebula-translate. Until 2026-08-06 this package had no stylesheet at all: its
     * templates and its two Alpine islands were built entirely from raw Tailwind utilities, and
     * they rendered only because the free package's `app.css` carried an `@source` line pointing
     * back into this repo. That line is gone.
     *
     * The first assertion is the one that matters, and it is the reason this test exists rather
     * than a class-name check: the package must now load its OWN stylesheet. Everything after it
     * measures that the theme's drawer and chip actually applied, because a package that is no
     * longer scanned has no fallback — a class that matches no rule renders as nothing at all.
     */
    test('the panel is the theme drawer, styled by the package itself', async ({ page }) => {
        await render(page, EDITOR);

        const ownStylesheet = await page.evaluate(() => Array.from(document.querySelectorAll('link'))
            .some((l) => (l as HTMLLinkElement).href.includes('Nebula_Translate/css/translate.css')));
        expect(ownStylesheet, 'the package does not load its own stylesheet').toBe(true);

        // The header button is the theme's, not a hand-built lookalike.
        const button = page.locator('button[title="Translations"]');
        await expect(button).toBeVisible();
        expect(
            await button.evaluate((el) => getComputedStyle(el).height),
            'the Translate button is not the theme button height',
        ).toBe('38px');

        await button.click();

        // The slide-over is the theme's drawer: pinned to the right edge at 32rem, with the
        // drawer's own surface. A sheet with no CSS is a full-width block, which is exactly what
        // this looked like before the stylesheet was wired into the layout.
        const sheet = page.locator('.nebula-translate-panel__sheet');
        await expect(sheet).toBeVisible();

        // `toBeVisible` is satisfied the moment `x-show` sets display, which is before the slide-in
        // transform has run: measured there, the sheet is still parked one full width off-screen.
        await page.waitForFunction(() => {
            const el = document.querySelector('.nebula-translate-panel__sheet');
            return !!el && Math.abs(el.getBoundingClientRect().right - window.innerWidth) < 1;
        });

        const geometry = await sheet.evaluate((el) => {
            const rect = el.getBoundingClientRect();
            const s = getComputedStyle(el);
            return {
                width: rect.width,
                rightGap: window.innerWidth - rect.right,
                background: s.backgroundColor,
                borderLeft: s.borderLeftWidth,
            };
        });
        expect(geometry.width, 'the drawer is not 32rem wide').toBeCloseTo(512, 0);
        expect(geometry.rightGap, 'the drawer is not pinned to the right edge').toBeCloseTo(0, 0);
        expect(geometry.background, 'the drawer has no surface, so .nebula-drawer__panel did not apply')
            .not.toBe('rgba(0, 0, 0, 0)');
        expect(geometry.borderLeft, 'the drawer has no left edge').not.toBe('0px');

        // Status is a theme chip with a tone, not a pair of Tailwind colour classes returned from
        // JavaScript. The tone is what carries the meaning, so a chip with no fill is a chip whose
        // modifier matched nothing.
        const chip = page.locator('.nebula-translate__lang .nebula-chip').first();
        await expect(chip).toBeVisible();
        const chipStyle = await chip.evaluate((el) => {
            const s = getComputedStyle(el);
            return { radius: s.borderTopLeftRadius, fill: s.backgroundColor };
        });
        expect(chipStyle.radius, 'the status chip is not a pill, so .nebula-chip matched no rule')
            .not.toBe('0px');
        expect(chipStyle.fill, 'the status chip has no tone, so its modifier matched no rule')
            .not.toBe('rgba(0, 0, 0, 0)');
    });
});

test.describe('Nebula CMS: the content editor', () => {
    let EDITOR = '';

    test.beforeEach(async ({ page }) => {
        EDITOR = await cmsPageEditorRoute(page);
    });

    /**
     * D37 for module-nebula-cms, last surfaces: the slide-over panels and the confirm dialogs.
     *
     * Ten panels shared one shape and wrote it out ten times, so "what a panel looks like in this
     * editor" was ten edits and in practice never happened to all ten. `.nebula-cms-drawer` is that
     * shape now. Two of them are measured here rather than one, because the whole claim is that
     * they are the SAME panel: version history comes from the right, the navigator from the left
     * and narrower, and nothing else about them differs.
     */
    test('the editor panels and dialogs share one shape', async ({ page }) => {
        await render(page, EDITOR);

        const openFromAppMenu = async (label: string) => {
            await page.locator('.nebula-cms-tb__app').click();
            // The app menu and the split-button menu carry the same items, so scope to the open
            // one rather than taking the first match in source order.
            await page.locator('.nebula-cms-menu--tb .nebula-cms-menu__item', { hasText: label })
                .first().click();
        };

        await openFromAppMenu('Version history');
        const right = page.locator('.nebula-cms-drawer').filter({ hasText: 'Version history' });
        await expect(right).toBeVisible();

        const rightBox = await right.evaluate((el) => {
            const r = el.getBoundingClientRect();
            const parent = el.parentElement!.getBoundingClientRect();
            const s = getComputedStyle(el);
            return {
                width: r.width,
                rightGap: parent.right - r.right,
                borderLeft: s.borderLeftWidth,
                borderRight: s.borderRightWidth,
                background: s.backgroundColor,
            };
        });
        expect(rightBox.width, 'the panel is not 28rem wide').toBe(448);
        expect(Math.abs(rightBox.rightGap), 'the panel is not pinned to the right edge').toBeLessThan(1);
        expect(rightBox.borderLeft, 'the panel has no left edge').not.toBe('0px');
        expect(rightBox.background, 'the panel has no surface').not.toBe('rgba(0, 0, 0, 0)');

        // The navigator is the one exception, and it is an exception in exactly two ways.
        //
        // Scoped to the panel that is open: all ten drawers are in the DOM at all times, so an
        // unscoped `.nebula-cms-drawer .nebula-cms-act` picks whichever one comes first in source
        // order, which is a hidden panel's close button.
        await right.locator('.nebula-cms-act').click();
        await openFromAppMenu('Navigator');
        const left = page.locator('.nebula-cms-drawer--left');
        await expect(left).toBeVisible();

        const leftBox = await left.evaluate((el) => {
            const r = el.getBoundingClientRect();
            const parent = el.parentElement!.getBoundingClientRect();
            const s = getComputedStyle(el);
            return {
                width: r.width,
                leftGap: r.left - parent.left,
                borderLeft: s.borderLeftWidth,
                borderRight: s.borderRightWidth,
                background: s.backgroundColor,
            };
        });
        expect(leftBox.width, 'the navigator is not 20rem wide').toBe(320);
        expect(Math.abs(leftBox.leftGap), 'the navigator is not pinned to the left edge').toBeLessThan(1);
        expect(leftBox.borderRight, 'the navigator has no right edge').not.toBe('0px');
        expect(leftBox.borderLeft, 'the navigator kept the right-hand panel border').toBe('0px');
        // Everything else about it is the shared panel.
        expect(leftBox.background).toBe(rightBox.background);

        // The navigator's section strip is the theme's tabs, like the inspector's.
        await expect(page.locator('.nebula-cms-drawer--left .nebula-tab')).toHaveCount(2);

        // A confirm dialog is centred, uses the theme frame, and its toggles are the theme switch
        // driven by aria-checked rather than a hand-built pill.
        await page.locator('.nebula-cms-drawer--left .nebula-cms-act').click();
        await openFromAppMenu('Editor preferences');

        // Scoped for the same reason as the panels: all three dialogs are always in the DOM.
        const dialog = page.locator('.nebula-cms-confirm__panel--wide');
        await expect(dialog).toBeVisible();
        const centred = await dialog.evaluate((el) => {
            const r = el.getBoundingClientRect();
            return {
                offCentre: Math.abs((r.left + r.right) / 2 - window.innerWidth / 2),
                background: getComputedStyle(el).backgroundColor,
            };
        });
        expect(centred.offCentre, 'the dialog is not centred').toBeLessThan(2);
        expect(centred.background, 'the dialog has no surface, so .nebula-modal--frame did not apply')
            .not.toBe('rgba(0, 0, 0, 0)');

        const toggle = page.locator('.nebula-cms-prefs .nebula-switch').first();
        await expect(toggle).toBeVisible();
        const before = await toggle.evaluate((el) => getComputedStyle(el).backgroundColor);
        await toggle.click();
        await expect(toggle).toHaveAttribute('aria-checked', 'true');
        await expect
            .poll(() => toggle.evaluate((el) => getComputedStyle(el).backgroundColor),
                { message: 'the switch looks identical on and off' })
            .not.toBe(before);
    });

    /**
     * D37 for module-nebula-cms, fourth surface: the editor shell and its toolbar.
     *
     * `editor.phtml` is the largest template in the estate, so it is being taken in slices; this
     * covers the first. What it pins hardest is the cross-file claim: the toolbar's dropdowns and
     * the outline tree's node menu were two copies of the same `$menuItem` string in two files, and
     * they are one `.nebula-cms-menu__item` now. A test that only looked at one of them would not
     * notice the other drifting back.
     */
    test('the editor shell and toolbar are styled by the package', async ({ page }) => {
        await render(page, EDITOR);

        // The editor takes the whole viewport rather than sitting in the admin layout.
        const shell = await page.locator('.nebula-cms-editor').evaluate((el) => {
            const s = getComputedStyle(el);
            const r = el.getBoundingClientRect();
            return { position: s.position, direction: s.flexDirection, width: r.width, height: r.height };
        });
        expect(shell.position, '.nebula-cms-editor matched no rule').toBe('fixed');
        expect(shell.direction).toBe('column');
        expect(shell.width).toBe(await page.evaluate(() => window.innerWidth));
        expect(shell.height).toBe(await page.evaluate(() => window.innerHeight));

        // Preview left, panel right, at a fixed 28rem.
        const columns = await page.locator('.nebula-cms-editor__body')
            .evaluate((el) => getComputedStyle(el).gridTemplateColumns);
        expect(columns, 'the body is not a two-column grid').toMatch(/ /);
        expect(columns.split(' ').pop(), 'the right panel is not 28rem').toBe('448px');

        // Toolbar buttons are borderless, and all one size.
        const tbButtons = await page.locator('.nebula-cms-tb__btn')
            .evaluateAll((els) => els.map((el) => {
                const s = getComputedStyle(el);
                return { border: s.borderTopWidth, font: s.fontSize };
            }));
        expect(tbButtons.length, 'the toolbar rendered no icon buttons').toBeGreaterThan(4);
        expect(tbButtons.filter((b) => b.border !== '0px').length, 'a toolbar button has a border').toBe(0);
        expect(new Set(tbButtons.map((b) => b.font)).size, 'mixed toolbar icon sizes').toBe(1);

        // The document status is a theme chip with a tone, not four hand-picked colour pairs.
        const status = page.locator('.nebula-cms-tb__status');
        await expect(status).toBeVisible();
        const statusStyle = await status.evaluate((el) => {
            const s = getComputedStyle(el);
            return { radius: s.borderTopLeftRadius, fill: s.backgroundColor };
        });
        expect(statusStyle.radius, 'the status is not a pill, so .nebula-chip matched no rule').not.toBe('0px');
        expect(statusStyle.fill, 'the status chip has no tone').not.toBe('rgba(0, 0, 0, 0)');

        // The Publish split button is joined: the two halves touch, and only the outer corners are
        // rounded. A gap here is what a plain `.nebula-btn` beside a plain button looks like.
        const split = await page.locator('.nebula-cms-tb__split').evaluate((el) => {
            const left = el.querySelector('.nebula-btn--primary')!.getBoundingClientRect();
            const right = el.querySelector('.nebula-cms-tb__split-more')!.getBoundingClientRect();
            const leftStyle = getComputedStyle(el.querySelector('.nebula-btn--primary')!);
            return {
                gap: right.left - left.right,
                innerRadius: leftStyle.borderTopRightRadius,
                outerRadius: leftStyle.borderTopLeftRadius,
            };
        });
        expect(Math.abs(split.gap), 'the Publish split button has a gap between its halves')
            .toBeLessThan(1);
        expect(split.innerRadius, 'the inner corner is still rounded, so the halves do not join').toBe('0px');
        expect(split.outerRadius).not.toBe('0px');

        // The cross-file claim: the toolbar's app menu uses the outline tree's menu component.
        await page.locator('.nebula-cms-tb__app').click();
        const menuItems = page.locator('.nebula-cms-menu--tb .nebula-cms-menu__item');
        await expect(menuItems.first()).toBeVisible();
        expect(await menuItems.count(), 'the app menu is empty').toBeGreaterThan(8);
        expect(
            await menuItems.first().evaluate((el) => getComputedStyle(el).display),
            '.nebula-cms-menu__item matched no rule in the toolbar',
        ).toBe('flex');
    });

    /**
     * D37 for module-nebula-cms, third surface: the inspector.
     *
     * The five picker cards are what this test is really for. Link, products, categories, widget
     * and variable were five copies of one card, differing only in icon, wording and which picker
     * they open, none of which is styling. A Link Button is added here rather than asserting on
     * whatever the seeded page happens to contain, because the seeded page is one HTML component
     * and has no picker field at all.
     *
     * Nothing is saved: the component is added to the editor's in-memory tree and the test never
     * clicks Save, so the CMS page on disk is untouched.
     */
    /**
     * Backlog item 8's runtime half for this package, and the surface that was reported: DevTools
     * on the inspector said "No label associated with a form field" and "A form field element
     * should have an id or name attribute" about the raw HTML box.
     *
     * Three panels, because they carry three different answers and each can regress on its own.
     * The inspector's fields are an x-for whose branches are mutually exclusive, so the id is per
     * FIELD and the label points at whichever control the field's type produced. Page settings is
     * the same shape keyed on the setting. The schedule drawer is singletons, plus the one case
     * that is not a field at all: a label over a radio group names nothing, so that group is a
     * role=radiogroup named by a span.
     */
    test('every field in the editor panels has a name the browser agrees with', async ({ page }) => {
        await render(page, EDITOR);

        // The Link Button is added FIRST, while nothing is selected: once the inspector is open
        // it covers the Add button, and the click times out waiting for something behind a panel.
        await page.locator('button:has-text("Add a Block")').last().click();
        await page.locator('.nebula-cms-card', { hasText: 'Link Button' }).click();

        const inspector = page.locator('.nebula-cms-inspector');

        // The seeded HTML component, because its one field is the raw HTML box DevTools reported
        // and no other component has one.
        await page.locator('.nebula-cms-node').first().click();
        await expect(inspector).toBeVisible();
        expect(await inspector.locator('textarea').count()).toBeGreaterThan(0);
        expect(await unnamedControls(inspector)).toEqual([]);

        // Then the Link Button, because that HTML component has exactly ONE field and one field
        // cannot tell a per-field id apart from a constant. A constant is the failure worth
        // catching: every field would answer to the same id and the labels would all name the
        // first one. That mutation survived until this used a component with several fields.
        // The inspector replaces the outline in the right column, so the tree has to come back
        // before another node can be picked. That is what the head's back button is for.
        await inspector.locator('.nebula-cms-inspector__head button').first().click();
        await page.locator('.nebula-cms-node', { hasText: 'Link Button' }).first().click();
        await expect(inspector).toBeVisible();

        const fieldIds = await inspector.locator('.nebula-field input, .nebula-field select, .nebula-field textarea')
            .evaluateAll((els) => els.map((el) => el.id));
        expect(fieldIds.length).toBeGreaterThan(1);
        expect(new Set(fieldIds).size, 'two inspector fields share an id, so one label names the other')
            .toBe(fieldIds.length);
        expect(await unnamedControls(inspector)).toEqual([]);

        const openFromAppMenu = async (label: string) => {
            await page.locator('.nebula-cms-tb__app').click();
            // The app menu and the split-button menu carry the same items, so scope to the open
            // one rather than taking the first match in source order.
            await page.locator('.nebula-cms-menu--tb .nebula-cms-menu__item', { hasText: label })
                .first().click();
        };

        await openFromAppMenu('Page settings');
        const settings = page.locator('.nebula-cms-drawer').filter({ hasText: 'Page settings' });
        await expect(settings).toBeVisible();
        // The settings load over ajax, so wait for a field rather than for the drawer. Asserting
        // straight after the drawer appears measures an empty panel, and an empty panel has no
        // unnamed controls in it.
        await expect(settings.locator('input, select, textarea').first()).toBeVisible();
        expect(await settings.locator('input, select, textarea').count()).toBeGreaterThan(2);
        expect(await unnamedControls(settings)).toEqual([]);

        // Close it first: an open drawer sits over the toolbar and the next menu click lands on it.
        await settings.locator('.nebula-cms-act').first().click();
        await expect(settings).toBeHidden();

        await openFromAppMenu('Schedule Publish');
        const schedule = page.locator('.nebula-cms-drawer').filter({ hasText: 'Publish from' });
        await expect(schedule).toBeVisible();

        // The end-date choice only appears once an end date is set, and it is the radio group.
        await schedule.locator('#nebula-cms-schedule-until').fill('2027-01-01T09:00');
        await expect(schedule.locator('[role="radiogroup"]')).toBeVisible();
        expect(
            await schedule.locator('[role="radiogroup"]').getAttribute('aria-labelledby'),
            'the radio group is named by nothing, so its heading is decoration',
        ).toBeTruthy();
    });

    test('the inspector uses the theme tabs, controls and one picker card', async ({ page }) => {
        await render(page, EDITOR);

        await page.locator('button:has-text("Add a Block")').last().click();
        await page.locator('.nebula-cms-card', { hasText: 'Link Button' }).click();

        // Adding a component does not select it, so the inspector stays closed until the new node
        // in the outline is clicked.
        await page.locator('.nebula-cms-node', { hasText: 'Link Button' }).first().click();

        const inspector = page.locator('.nebula-cms-inspector');
        await expect(inspector).toBeVisible();

        // The section strip is the theme's tab component, not two buttons dressed as tabs.
        const active = page.locator('.nebula-cms-inspector__tabs .nebula-tab.is-active');
        await expect(active).toHaveCount(1);
        expect(
            await active.evaluate((el) => getComputedStyle(el).borderBottomColor),
            'the active tab has no underline, so .nebula-tab matched no rule',
        ).not.toBe('rgba(0, 0, 0, 0)');

        // The header's back and close buttons are the borderless in-row kind, and the editable
        // component name is deliberately NOT a `.nebula-control`: a bordered box under the
        // component's type would read as a field the author has to fill in.
        const headButtons = await page.locator('.nebula-cms-inspector__head button')
            .evaluateAll((els) => els.map((el) => getComputedStyle(el).borderTopWidth));
        expect(headButtons.length).toBe(2);
        expect(headButtons.filter((w) => w !== '0px').length, 'a header button has a border').toBe(0);
        expect(
            await page.locator('.nebula-cms-inspector__name').evaluate((el) => getComputedStyle(el).borderTopWidth),
            'the instance-name input is bordered, so it reads as a field to fill in',
        ).toBe('0px');

        // A Link Button carries a link field, which renders the shared picker card.
        const card = page.locator('.nebula-cms-picker-card').first();
        await expect(card).toBeVisible();
        const cardStyle = await card.evaluate((el) => {
            const s = getComputedStyle(el);
            return { border: s.borderTopWidth, radius: s.borderTopLeftRadius };
        });
        expect(cardStyle.border, '.nebula-cms-picker-card matched no rule').not.toBe('0px');
        expect(cardStyle.radius).not.toBe('0px');

        // Its call to action is the theme's full-width primary, and its summary reads as empty.
        const cta = card.locator('.nebula-btn--primary.nebula-btn--block');
        await expect(cta).toBeVisible();
        expect(
            await cta.evaluate((el) => el.getBoundingClientRect().width),
        ).toBeCloseTo(
            await card.evaluate((el) => {
                const s = getComputedStyle(el);
                return el.getBoundingClientRect().width - parseFloat(s.paddingLeft)
                    - parseFloat(s.paddingRight) - 2 * parseFloat(s.borderLeftWidth);
            }),
            0,
        );

        const label = card.locator('.nebula-cms-picker-card__label');
        await expect(label).toHaveClass(/is-empty/);
        const muted = await page.evaluate(() =>
            getComputedStyle(document.documentElement).getPropertyValue('--nebula-text-muted').trim());
        expect(muted, 'the theme has no muted text token').not.toBe('');
    });

    /**
     * The raw HTML field sizes to what is in it.
     *
     * Opening a stock Magento page puts its whole body into one HTML component, and the field
     * showed four rows of it. That reads as truncated content rather than as a scrollable box, and
     * it was the reported symptom. `field-sizing: content` on `.nebula-control--auto-height` is the
     * fix; the bounds around it are the rest of it, because unbounded growth just moves the problem
     * to the panel's own controls being pushed out of reach.
     *
     * Three separate things have to hold and each can fail on its own, so each is asserted against
     * the mechanism rather than against a number in the stylesheet:
     *
     *   the rule matched at all                → computed field-sizing
     *   the height follows the content         → the same field, measured with a long value and
     *                                            then a short one, has to shrink
     *   the growth stops                       → the long value is at the ceiling, not past it
     *
     * The shrink is the one that matters most: a field that is merely tall would pass a "taller
     * than four rows" assertion without sizing to anything.
     */
    test('the raw HTML field grows to its content and stops at the ceiling', async ({ page }) => {
        await render(page, EDITOR);

        // The seeded page is a single HTML component holding the whole legacy body.
        await page.locator('.nebula-cms-node').first().click();

        const field = page.locator('.nebula-cms-inspector textarea.nebula-cms-code').first();
        await expect(field).toBeVisible();

        // The bounds are read back rather than restated, because the arithmetic that turns `lh`
        // into pixels is the browser's and duplicating it here only tests the duplicate. What the
        // numbers below pin is that the bounds are a sane number of LINES, which is the intent
        // `lh` exists to express and the thing a careless edit would break.
        const metrics = await field.evaluate((el) => {
            const s = getComputedStyle(el);
            return {
                sizing: s.fieldSizing,
                line: parseFloat(s.lineHeight),
                floor: parseFloat(s.minHeight),
                ceiling: parseFloat(s.maxHeight),
                height: el.getBoundingClientRect().height,
            };
        });

        expect(metrics.sizing, '.nebula-control--auto-height matched no field-sizing rule')
            .toBe('content');
        expect(metrics.ceiling / metrics.line, 'the ceiling is too few lines to edit HTML in')
            .toBeGreaterThanOrEqual(16);
        expect(metrics.floor / metrics.line, 'the floor is back to a single-line control')
            .toBeGreaterThanOrEqual(6);

        // The seeded page is a whole legacy body in one field, so it is against the ceiling.
        expect(metrics.height).toBeCloseTo(metrics.ceiling, 0);

        // The control: the same element, one short line. If it stays tall, the height came from
        // somewhere other than the content and the assertion above proved nothing.
        await field.fill('<p>x</p>');
        const short = await field.evaluate((el) => el.getBoundingClientRect().height);
        expect(short).toBeLessThan(metrics.height);

        // ...and it stops at the code field's floor rather than collapsing to one line, which is
        // what makes it still read as a code field when the component is new and empty.
        expect(short).toBeCloseTo(metrics.floor, 0);
    });

    /**
     * D37 for module-nebula-cms, first two surfaces.
     *
     * This package is the last one the free `app.css` still scans, and it is the largest: 588 class
     * attributes across four templates. The conversion is being done a template at a time, smallest
     * first, so the scan line stays until the last of them lands. What this test pins is the two
     * that are done, so the remaining work cannot quietly undo them.
     *
     * Two of the utility strings in these files had been hoisted into PHP variables because they
     * had to be repeated, which is the clearest possible sign that they were components wanting a
     * name. Those are `.nebula-cms-iconbtn` and `.nebula-cms-menu__item` now.
     */
    test('the outline tree and Add panel are styled by the package', async ({ page }) => {
        await render(page, EDITOR);

        const ownStylesheet = await page.evaluate(() => Array.from(document.querySelectorAll('link'))
            .some((l) => (l as HTMLLinkElement).href.includes('Nebula_Cms/css/cms-editor.css')));
        expect(ownStylesheet, 'the package does not load its own stylesheet').toBe(true);

        // The tree's head buttons are the bordered square; a node row's are the borderless one.
        // That difference is the point: the row already has its own hover surface, so bordered
        // buttons inside it would draw four boxes inside one.
        const headBtn = await page.locator('.nebula-cms-tree__head .nebula-cms-iconbtn').first()
            .evaluate((el) => {
                const r = el.getBoundingClientRect();
                return { border: getComputedStyle(el).borderTopWidth, ratio: r.width / r.height };
            });
        expect(headBtn.border, '.nebula-cms-iconbtn matched no rule').not.toBe('0px');
        expect(headBtn.ratio, 'the head icon button is not square').toBeCloseTo(1, 1);

        const node = page.locator('.nebula-cms-node').first();
        await expect(node).toBeVisible();
        const rowStyle = await node.evaluate((el) => {
            const s = getComputedStyle(el);
            return { display: s.display, cursor: s.cursor };
        });
        expect(rowStyle.display, '.nebula-cms-node matched no rule').toBe('flex');
        expect(rowStyle.cursor, 'the node row does not read as draggable').toBe('move');

        // EVERY button in the row, not the first one that happens to be borderless. Asking only
        // about `.nebula-cms-act` cannot see a button that left that class: a mutation swapping one
        // edit button for the bordered square survived, because the next `.nebula-cms-act` along
        // was still fine.
        const rowButtons = await node.locator('.nebula-cms-node__actions button')
            .evaluateAll((els) => els.map((el) => getComputedStyle(el).borderTopWidth));
        expect(rowButtons.length, 'the node row has no actions').toBeGreaterThan(2);
        expect(
            rowButtons.filter((w) => w !== '0px').length,
            'a button in the node row has a border, so it draws a box inside the row',
        ).toBe(0);

        // The Add panel is a slide-over pinned to the right of the editor body, 32rem wide.
        await page.locator('button:has-text("Add a Block")').last().click();
        const panel = page.locator('.nebula-cms-add');
        await expect(panel).toBeVisible();
        await page.waitForFunction(() => {
            const el = document.querySelector('.nebula-cms-add');
            if (!el) return false;
            const parent = el.parentElement!.getBoundingClientRect();
            return Math.abs(el.getBoundingClientRect().right - parent.right) < 1;
        });

        const geometry = await panel.evaluate((el) => {
            const s = getComputedStyle(el);
            return { width: el.getBoundingClientRect().width, borderLeft: s.borderLeftWidth };
        });
        expect(geometry.width, 'the Add panel is not 32rem wide').toBeCloseTo(512, 0);
        expect(geometry.borderLeft, 'the Add panel has no left edge').not.toBe('0px');

        // Exactly one category pill is the current scope, and it is filled with the primary.
        //
        // Scoped to this panel. The variable picker uses the same pill component for its own type
        // filter, and its default is also "All", so a page-wide locator finds two active pills and
        // both are correct.
        const pills = panel.locator('.nebula-cms-pill');
        const active = panel.locator('.nebula-cms-pill.is-active');
        await expect(active).toHaveCount(1);

        const primary = await page.evaluate(() =>
            getComputedStyle(document.documentElement).getPropertyValue('--nebula-primary').trim());
        const asRgb = await page.evaluate((hex) => {
            const probe = document.createElement('span');
            probe.style.color = hex;
            document.body.appendChild(probe);
            const value = getComputedStyle(probe).color;
            probe.remove();
            return value;
        }, primary);

        await expect
            .poll(() => active.evaluate((el) => getComputedStyle(el).backgroundColor),
                { message: 'the selected pill is not filled with the primary' })
            .toBe(asRgb);
        expect(
            await pills.last().evaluate((el) => getComputedStyle(el).backgroundColor),
            'an unselected pill looks the same as the selected one',
        ).not.toBe(asRgb);
    });

    /**
     * The full-screen editor is an Alpine application that renders no `#container` page body, so
     * the element-count detector does not apply. Its landmark is the editor root itself, which is
     * exactly what "the dead editor route" in the audit was missing.
     */
    test('nebula_cms/editor mounts the editor for a real page', async ({ page }) => {
        const result = await render(page, EDITOR);

        expectHealthy(result, EDITOR);
        await expect(page).toHaveTitle(/Nebula Content Editor/);
        await expect(page.locator('.nebula-cms-editor')).toHaveCount(1);
    });

    /**
     * The Pro-to-Pro seam, observed where it actually happens. Nebula Translate contributes its
     * panel INTO the CMS editor, so the panel appearing here is the only place that integration is
     * visible at all. It renders inside the free theme, which is the rule that shapes all Pro work.
     */
    test('the Translate panel from a different Pro package renders inside the editor', async ({ page }) => {
        await render(page, EDITOR);

        await expect(
            page.locator('.nebula-translate'),
            'Nebula Translate contributes this panel into the CMS editor. Its absence means the '
            + 'two Pro packages have stopped composing.',
        ).toHaveCount(1);
    });
});

test.describe('The admin pages Pro packages render into', () => {
    /**
     * The dashboard is replaced rather than added: the Pro package removes Magento's block and
     * renders a grid in its place. This asserts what is true either way, because a dashboard that
     * renders nothing is the defect worth catching whichever of the two is showing.
     */
    test('admin/dashboard renders the Pro dashboard in place of the stock one', async ({ page }) => {
        const route = 'admin/dashboard';
        const result = await render(page, route);

        expectHealthy(result, route);
        await expect(page).toHaveTitle(/Dashboard/);

        const dashboard = page.locator('.nebula-dashboard');
        test.skip(
            (await dashboard.count()) === 0,
            'Magento\'s stock dashboard is showing, so Nebula Pro is not installed on this shop.',
        );

        // A dashboard is per admin user, so a fresh account legitimately has no widgets. Both
        // outcomes are correct; rendering NEITHER is the defect worth catching, and is what a
        // replaced-but-broken dashboard would look like.
        const widgets = await page.locator('.grid-stack-item, .nebula-dashboard-widget').count();
        if (widgets === 0) {
            await expect(
                dashboard,
                'The Pro dashboard rendered no widgets and no empty state, which is what a '
                + 'dashboard that replaced the stock one and then failed would look like.',
            ).toContainText(/dashboard is empty|Add widgets/i);
        }
    });

    /**
     * Category Hero adds no route of its own: it injects a launcher into the category form's
     * Content tab. The launcher only renders when the feature is enabled, so a default install
     * skips rather than fails. A skipped test that says why is honest; a passing test that asserted
     * nothing would not be.
     */
    test('the Category Hero launcher appears on a category when enabled', async ({ page }) => {
        const route = 'catalog/category/edit/id/7';
        const result = await render(page, route);

        expectHealthy(result, route);
        expectNotAnEmptyShell(result, route);

        const launcher = page.locator('.nebula-hero-launch');
        test.skip(
            (await launcher.count()) === 0,
            'nebula_category_hero/general/enabled is 0 (the package default). Enable it with '
            + 'bin/magento config:set nebula_category_hero/general/enabled 1 to exercise this.',
        );

        // Getting to the launcher is two steps a merchant takes and a naive test does not.
        //
        // The category form opens with the Category Tree drawer open ON PURPOSE, and its backdrop
        // covers the form at z-index 2147483647, so nothing behind it is clickable until the drawer
        // is dismissed. Escape is what the drawer itself binds.
        await page.keyboard.press('Escape');
        await expect(page.locator('.nebula-scrim').filter({ visible: true })).toHaveCount(0);

        // Then the Content tab, which is not the tab the form opens on. Present in the DOM is not
        // the same as reachable, and the difference is these two steps: asserting visibility
        // without them would pass on a launcher nobody could ever see.
        await page.locator('button.nebula-tab', { hasText: 'Content' }).first().click();

        await expect(launcher).toBeVisible();
        await expect(launcher).toContainText(/Nebula Hero/i);
    });
});

/**
 * The control, and the reason to believe anything above.
 *
 * IT WENT RED ON 2026-08-22 BECAUSE THE PAGE WAS FIXED. `tax/rate/add` was the known-empty page:
 * 200, full Nebula chrome, 14 elements inside `#container` and no form. This control pointed the
 * empty-shell oracle at it and required the oracle to fire, so that a detector which had quietly
 * stopped discriminating could not report every page as healthy for ever. Its own failure message
 * named the two possibilities. The answer is the good one.
 *
 * `Nebula-Admin 76bece7a`, 2026-08-21, "Three admin pages that looked fine and did nothing": the
 * controller hands the block its form with `->assign('form', ...)`, which writes `_viewVars`, and
 * the block read `getData('form')`, which is a DIFFERENT BAG. It got null, `getRenderedFormHtml`
 * returned '', and the page had never had a form on it. Both now read `_viewVars` first. That is
 * the `assign()` vs `getData()` handshake the silent-failures plan lists as ungated and not
 * statically detectable — this control is the only thing in the suite that ever caught one.
 *
 * The old control could not survive that, because it needed a broken route to keep existing. This
 * one does not. It asks the same question in two halves:
 *
 *   1. `tax/rate/add` renders its form. A regression test for the fix, on the named fields, so the
 *      bag mismatch cannot come back unseen.
 *   2. The oracle still fires on a shell. A real admin page is loaded, its `#container` is reduced
 *      to chrome in the browser, and the SAME measurement is asked of it. Same selector, same
 *      threshold, same code path — and no dependence on anything in the estate being broken.
 *
 * Half 2 is the part that must never be deleted. Without it the suite has no evidence that a
 * green run means anything.
 */
test.describe('Control: the empty-shell oracle discriminates', () => {
    test('tax/rate/add renders its form, the way it did not until 2026-08-21', async ({ page }) => {
        const result = await render(page, 'tax/rate/add');

        expectHealthy(result, 'tax/rate/add');
        expectNotAnEmptyShell(result, 'tax/rate/add');

        // The fields, not just the element count. A count going up proves something rendered; only
        // the field names prove it is the tax rate form and not more chrome.
        await expect(page.locator('#rate-form')).toHaveCount(1);
        for (const field of ['code', 'tax_postcode', 'tax_region_id', 'tax_country_id', 'rate']) {
            await expect(
                page.locator(`#rate-form [name="${field}"]`),
                `tax/rate/add lost its ${field} field. The assign()/getData() bag mismatch fixed in `
                + `76bece7a is the way this page went blank before, and nothing else in this suite `
                + `can see that class.`,
            ).toHaveCount(1);
        }
    });

    test('the oracle fires when #container holds nothing but chrome', async ({ page }) => {
        const real = await render(page, 'tax/rate/add');
        expect(real.contentElements).toBeGreaterThan(EMPTY_PAGE_ELEMENTS);

        // The exact failure the audit found, reproduced on a real rendered admin document rather
        // than borrowed from whichever route happens to be broken this month: chrome around
        // nothing. Title, breadcrumb and a button, which is what those pages had.
        await page.evaluate(() => {
            const container = document.querySelector('#container');
            if (container) {
                container.innerHTML = '<div class="page-title-wrapper"><h1 class="page-title">'
                    + '<span>New Tax Rate</span></h1></div><div class="page-actions">'
                    + '<button type="button"><span>Save Rate</span></button></div>';
            }
        });

        const shell = { ...real, contentElements: await countContent(page) };
        expect(shell.contentElements).toBeLessThan(EMPTY_PAGE_ELEMENTS);
        expect(
            () => expectNotAnEmptyShell(shell, 'tax/rate/add (emptied in the browser)'),
            'The empty-shell oracle did not fire on a container holding nothing but chrome. Every '
            + 'green assertion in this file is worthless until that is fixed.',
        ).toThrow();
    });
});
