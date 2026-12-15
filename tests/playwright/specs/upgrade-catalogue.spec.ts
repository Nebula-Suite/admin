import { test, expect, Page } from '@playwright/test';
import * as crypto from 'crypto';
import { env } from '../support/env';

/**
 * The "Free vs Pro" screen (#132).
 *
 * Two runs, selected by UPGRADE_STATE, because the thing under test is a config flag and a
 * spec cannot flip it: `on` proves the screen renders with the theme's own styling, `off` proves it
 * disappears rather than emptying. A 200 with no cards on it would be a failure that reads as a
 * pass, so the off run asserts the absence of the screen AND what the server answered.
 */
const STATE = process.env.UPGRADE_STATE ?? 'on';

/**
 * An admin URL here carries a secret key, and the key is tied to the session: a hand-built path,
 * or one saved from an earlier run, is redirected to the dashboard rather than refused, so a spec
 * asserting on the result would be asserting about the dashboard. Both runs therefore take the URL
 * off the menu entry in the session they are running in.
 */
const MENU_LINK = 'a[href*="nebula_upgrade/features"]';
const FOOTER_LINK = '.nebula-sidebar-footer a[href*="nebula_upgrade/features"]';

/** The card titles the free-side catalogue is supposed to produce, fourteen cards for fifteen keys. */
const EXPECTED_TITLES = [
    'Nebula Content',
    'Content Translation',
    'Translate with AI',
    'Landing Pages with Nebula Content',
    'Menu Manager',
    'Category Hero',
    'Automated Merchandising',
    'Nebula Image',
    'Customizable Dashboard',
    'Email Block Builder',
    'Canonical & hreflang',
    'Labels by Conditions',
    'Smart Categories',
    'Search Analytics',
];

/**
 * The sidebar rendered, and rendered fully.
 *
 * Every assertion below counts one link. A sidebar that failed to render produces zero of them and
 * is indistinguishable from a link that was correctly hidden, so the count that matters first is the
 * one nobody was asking about: how many menu links are there at all.
 */
async function assertSidebarRendered(page: Page): Promise<number> {
    await expect(page.locator('.nebula-sidebar-footer')).toHaveCount(1);
    const links = await page.locator('.nebula-menu-item, .nebula-menu-item-muted, .nebula-menu-item-active').count();
    expect(links, 'the sidebar rendered no menu items, so any absence below proves nothing').toBeGreaterThan(10);

    return links;
}

/**
 * Digest of the stylesheet the browser actually received. The screen's whole claim is that it needs
 * no new CSS, which is only meaningful against the committed app.css: rendering against a locally
 * modified one would be consistent with the claim and with somebody else's edits supplying a class.
 */
async function servedAppCssDigest(page: Page): Promise<{ href: string; sha256: string; bytes: number }> {
    const href = await page.locator('link[rel="stylesheet"][href*="app.css"]').first().getAttribute('href');
    expect(href, 'the admin page linked no app.css').toBeTruthy();

    const response = await page.request.get(href as string);
    expect(response.status(), `app.css did not load from ${href}`).toBe(200);
    const body = await response.body();

    return {
        href: href as string,
        sha256: crypto.createHash('sha256').update(body).digest('hex'),
        bytes: body.byteLength,
    };
}

test.describe('Upgrade catalogue screen', () => {
    test.skip(STATE !== 'on', 'runs only with the master switch on');

    test('lists every Pro feature, styled by the theme the install already ships', async ({ page }) => {
        await page.goto(`${env.adminUrl}/admin/dashboard`);
        const keyedUrl = await page.locator(MENU_LINK).first().getAttribute('href');
        expect(keyedUrl, 'no menu entry to reach the screen by').toBeTruthy();

        const response = await page.goto(keyedUrl as string);
        expect(response?.status(), 'the screen did not answer 200').toBe(200);

        const css = await servedAppCssDigest(page);
        console.log(`served app.css: ${css.href} sha256=${css.sha256} bytes=${css.bytes}`);
        if (process.env.EXPECTED_APP_CSS_SHA) {
            expect(css.sha256, 'the served app.css is not the committed one').toBe(process.env.EXPECTED_APP_CSS_SHA);
        }

        // Whole titles compared as a set. `hasText` is a substring match, and "Nebula Content" is
        // inside "Landing Pages with Nebula Content", so a per-title count would fail on a page
        // that is entirely correct.
        const titles = await page.locator('.nebula-option-card__title')
            .evaluateAll((els) => els.map((el) => (el.textContent ?? '').trim()));
        expect(titles.slice().sort()).toEqual(EXPECTED_TITLES.slice().sort());

        // The storefront renderer is inside Nebula Content rather than beside it: it is on the page
        // as body copy, and it is not one of the cards.
        expect(titles).not.toContain('Nebula Content on the storefront');
        await expect(page.getByText('Nebula Content on the storefront')).toHaveCount(1);

        // Styling, not markup. A card whose border and background come from the theme proves the
        // classes resolved; grepping the HTML would prove only that the class attribute is there.
        const card = page.locator('.nebula-option-card').nth(1);
        const painted = await card.evaluate((el) => {
            const style = getComputedStyle(el);
            return {
                borderTopWidth: style.borderTopWidth,
                backgroundColor: style.backgroundColor,
                borderRadius: style.borderTopLeftRadius,
            };
        });
        expect(painted.borderTopWidth).not.toBe('0px');
        expect(painted.backgroundColor).not.toBe('rgba(0, 0, 0, 0)');
        expect(painted.borderRadius).not.toBe('0px');

        // The utility half of the same question: the card grid has to actually be a grid.
        const gridDisplay = await page.locator('.grid').first().evaluate((el) => getComputedStyle(el).display);
        expect(gridDisplay).toBe('grid');

        // The screen renders on a Free install only, so every card offers and none reads installed.
        await expect(page.locator('.nebula-chip-accent')).toHaveCount(EXPECTED_TITLES.length);
        await expect(page.locator('.nebula-chip-ok')).toHaveCount(0);
        await expect(page.locator('a.nebula-btn--primary')).toHaveCount(1);

        await page.screenshot({ path: 'test-results/upgrade-catalogue.png', fullPage: true });
    });

    test('is reachable from the admin menu', async ({ page }) => {
        await page.goto(`${env.adminUrl}/admin/dashboard`);
        await expect(page.locator('a[href*="nebula_upgrade/features"]').first()).toHaveCount(1);
    });
});

test.describe('Upgrade catalogue screen, master switch off', () => {
    test.skip(STATE !== 'off', 'runs only with the master switch off');

    test('the screen is gone rather than empty', async ({ page }) => {
        // The entry is still in the sidebar with the switch off (see the known failure below), so
        // this takes the URL from there. When the menu block is fixed there will be nothing to
        // click, which is the better outcome and is asserted as such.
        await page.goto(`${env.adminUrl}/admin/dashboard`);
        if (await page.locator(MENU_LINK).count() === 0) {
            console.log('switch off: no menu entry at all, nothing to reach the screen by');
            return;
        }

        const keyedUrl = await page.locator(MENU_LINK).first().getAttribute('href') as string;
        const response = await page.goto(keyedUrl);
        const status = response?.status();
        const body = await page.content();
        console.log(`switch off: ${keyedUrl} answered ${status}`);
        console.log(`switch off: page title is ${await page.title()}`);

        expect(body, 'the screen rendered with the master switch off').not.toContain('nebula-option-card__title');
        await expect(page.locator('.nebula-option-card')).toHaveCount(0);
        // And it is a refusal rather than a blank page: an empty 200 would read as a pass.
        expect((await page.locator('body').innerText()).toLowerCase()).toMatch(/404|not found/);

        await page.screenshot({ path: 'test-results/upgrade-switch-off.png', fullPage: true });
    });

    /** The catalogue is reached through the System menu entry only; the sidebar footer carries no link to it. */
    test('the sidebar footer carries no link to it', async ({ page }) => {
        await page.goto(`${env.adminUrl}/admin/dashboard`);
        const links = await assertSidebarRendered(page);
        console.log(`switch off: ${links} sidebar menu items rendered`);

        await expect(page.locator(FOOTER_LINK)).toHaveCount(0);
    });

    /**
     * KNOWN FAILURE, and deliberately left as one.
     *
     * `dependsOnConfig` on the menu entry is correct and works under a stock admin theme. Nebula's
     * own sidebar does not honour it: `Nebula\Core\Block\Menu::buildMenuTree()` walks the raw
     * menu where core walks `Menu\Filter\Iterator`, which is the thing that skips items that are
     * disabled or not permitted. So the entry survives the switch being off, and the screen behind
     * it is still a 404. Filed separately; this stays as an expected failure so it turns red the
     * day somebody fixes the block, rather than being quietly forgotten.
     *
     * Six loads, not one. The pool runs up to five workers with independent realpath caches, so a
     * single absent link could be one lucky worker rather than the setting taking effect.
     */
    test('the menu entry is gone too', async ({ page }) => {
        test.fail();

        for (let i = 0; i < 6; i++) {
            await page.goto(`${env.adminUrl}/admin/dashboard`);
            const links = await assertSidebarRendered(page);
            console.log(`switch off, load ${i + 1}: ${links} sidebar menu items, ` +
                `${await page.locator(MENU_LINK).count()} link(s) to the catalogue`);
            await expect(page.locator(MENU_LINK), `load ${i + 1} still offered the menu entry`)
                .toHaveCount(0);
        }
    });
});
