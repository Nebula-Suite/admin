import { test, expect, Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Render tests for the two admin surfaces `nebula/module-passkey` adds.
 *
 * This package is a free companion to the theme, not a Pro package, so it lives here rather than
 * in `pro-admin-routes.spec.ts`. The reason for testing it the same way is the same reason: on
 * 2026-08-06 this module was audited for the first time and 28 of the 101 CSS classes its two
 * templates used were emitted by no stylesheet in the estate. The page returned 200 throughout.
 * Only rendering it shows that.
 *
 * There is a second, sharper reason. Both surfaces are Alpine components whose markup was rewritten
 * from raw utilities to component classes in one commit. A conversion that renamed a class in the
 * template and forgot it in the stylesheet produces a page that still returns 200, still has all
 * its elements, and looks wrong. So these tests assert on the component classes by name.
 */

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
    await page.waitForTimeout(1200);

    return {
        status: response?.status() ?? 0,
        bodyText: await page.locator('body').innerText({ timeout: 5000 }).catch(() => ''),
        contentElements: await page.evaluate(() => {
            const main = document.querySelector('#container') || document.body;
            return main.querySelectorAll('*').length;
        }),
        errors,
    };
}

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

test.describe('Nebula Passkey: credential management', () => {
    const ROUTE = 'nebulapasskey/passkey/index';

    /**
     * Deliberately NOT held to the element-count floor `pro-admin-routes.spec.ts` uses, for the
     * same reason the Pro dashboard is exempt there: an administrator who has registered nothing
     * gets the documented empty state, which is legitimately sparse. Measured on this install, the
     * page renders 20 elements inside `#container` against a known-empty page's 14, and no
     * threshold can separate those two honestly.
     *
     * So the landmarks below carry the whole load, and they are the stronger oracle anyway. A dead
     * route has no `.nebula-passkey` root, no empty state, and no button the theme has styled.
     */
    test('nebulapasskey/passkey/index renders the manager, not just the shell', async ({ page }) => {
        const result = await render(page, ROUTE);

        expectHealthy(result, ROUTE);
        await expect(page.locator('.nebula-passkey')).toHaveCount(1);
    });

    /**
     * One heading, not two. Until 2026-08-06 the template rendered an `<h2>My Passkeys</h2>` under
     * a page title already saying "My Passkeys", so the phrase appeared twice about seventy pixels
     * apart. That is the same defect recorded against the Nebula form pages, and nothing but
     * looking at the page catches it.
     *
     * Counted across the whole document, and filtered to what is actually on screen. The first
     * version of this scoped the count to `#container` and could not fail: Magento's `.page-title`
     * renders OUTSIDE `#container`, so restoring the duplicate `<h2>` still left exactly one
     * heading inside it. A mutation run found that; the assertion had been written against where
     * the second heading was assumed to be rather than where it is.
     *
     * The visibility filter matters as much. The admin ships several dialogs whose headings sit in
     * the DOM permanently hidden, so an unfiltered count is noise that would drift over time.
     */
    test('the page names itself once', async ({ page }) => {
        await render(page, ROUTE);

        const visibleTitles = await page.evaluate(() =>
            [...document.querySelectorAll('h1, h2, h3')].filter(
                (h) => (h as HTMLElement).checkVisibility()
                    && (h.textContent || '').trim() === 'My Passkeys',
            ).length);

        expect(
            visibleTitles,
            'The page shows its own title more than once.',
        ).toBe(1);
    });

    /**
     * A fresh administrator has registered nothing, so the documented empty state IS the page. That
     * makes it the surface worth asserting: if the Alpine component failed to mount, or the
     * `x-if` template never rendered, this is what disappears while the page still returns 200.
     */
    test('an administrator with no passkeys sees the empty state', async ({ page }) => {
        await render(page, ROUTE);

        await expect(page.locator('.nebula-passkey__empty')).toHaveCount(1);
        await expect(page.locator('.nebula-passkey__empty')).toContainText('No passkeys registered');
    });

    /**
     * The D37 conversion, asserted where it can actually fail. `.nebula-btn--primary` is the free
     * theme's component class, so this also proves the Pro-style rule holds for a companion
     * package: the button is styled by the theme it renders inside, not by utilities of its own.
     *
     * The oracle is the computed background, not the class attribute. A class that is present but
     * matches no rule is exactly the failure this package shipped with, and `toHaveClass` cannot
     * see it.
     */
    test('the Add Passkey button is styled by the theme, not by dead utilities', async ({ page }) => {
        await render(page, ROUTE);

        const button = page.locator('.nebula-passkey__header .nebula-btn--primary');
        await expect(button).toHaveCount(1);

        const background = await button.evaluate((el) => getComputedStyle(el).backgroundColor);
        expect(
            background,
            'The primary button has no background, so .nebula-btn--primary matched no rule.',
        ).not.toBe('rgba(0, 0, 0, 0)');
    });

    /**
     * The module's own stylesheet has to reach the page, or every `.nebula-passkey__*` class is
     * inert. Observed as a rule that only this file declares.
     */
    test('the package stylesheet is loaded on the page', async ({ page }) => {
        await render(page, ROUTE);

        const padding = await page
            .locator('.nebula-passkey')
            .evaluate((el) => getComputedStyle(el).paddingTop);

        expect(
            padding,
            'The .nebula-passkey wrapper has no padding, so css/passkey.css never loaded.',
        ).not.toBe('0px');
    });
});

test.describe('Nebula Passkey: dates in the viewer timezone', () => {
    test.use({ timezoneId: 'Europe/Amsterdam', locale: 'en-US' });

    test('a stored UTC time late in the day shows as the next day', async ({ page }) => {
        await render(page, 'nebulapasskey/passkey/index');

        await page.evaluate(() => {
            const root = document.querySelector('.nebula-passkey');
            (window as any).Alpine.$data(root).credentials = [{
                entityId: 1,
                friendlyName: 'Key',
                createdAt: '2026-01-01 23:30:00',
                lastUsedAt: '2026-03-31 22:30:00',
                editing: false,
                editName: 'Key',
            }];
        });

        const cells = page.getByRole('row', { name: /Key/ }).getByRole('cell');
        await expect(cells.nth(1)).toHaveText('Jan 2, 2026');
        await expect(cells.nth(2)).toHaveText('Apr 1, 2026');
    });
});

/**
 * The login page, signed out.
 *
 * Its own project state: the `chromium` project reuses a stored super-admin session, and an
 * authenticated request to the login route redirects to the dashboard. A test that inherited that
 * session would assert against the wrong page and pass while proving nothing.
 */
test.describe('Nebula Passkey: the sign-in affordance', () => {
    test.use({ storageState: { cookies: [], origins: [] } });

    test('the login page offers passkey sign-in below the password form', async ({ page }) => {
        const response = await page.goto(adminUrl(''), { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(1200);

        expect(response?.status()).toBe(200);
        await expect(page.locator('#username')).toHaveCount(1);
        await expect(page.locator('.nebula-passkey-login')).toHaveCount(1);
        await expect(page.locator('.nebula-passkey-login .nebula-btn')).toContainText(
            'Sign in with Passkey',
        );
    });

    /**
     * The control for the block above. The passkey affordance is `x-show="isSupported"`, so a
     * browser without WebAuthn hides it; asserting only that the markup exists would pass on a
     * page where it is permanently invisible. Chromium supports WebAuthn, so here it must be
     * visible, and this is what fails if `x-cloak` is never released because Alpine did not mount.
     */
    test('the passkey button is actually visible, not left cloaked', async ({ page }) => {
        await page.goto(adminUrl(''), { waitUntil: 'domcontentloaded' });
        await page.waitForTimeout(1200);

        await expect(page.locator('.nebula-passkey-login')).toBeVisible();
    });
});

/**
 * The administrator's own two-step verification page, added 2026-08-11.
 *
 * Rendered for the same reason the passkey manager above is: this page is three mutually exclusive
 * states rendered by PHP, and the one a fresh administrator sees is the shortest of them. A state
 * that failed to render leaves a page that still returns 200 and still has a title.
 *
 * It is also the first surface in this package built with no Alpine at all. Every action is a form
 * post, deliberately, because each one writes and a GET that started an enrolment could be
 * triggered by an image tag on any admin page. So the oracle here is entirely server-rendered
 * markup, and there is no `x-cloak` to wait for.
 */
test.describe('Nebula Passkey: two-step verification', () => {
    const ROUTE = 'nebulapasskey/totp/index';

    test('nebulapasskey/totp/index renders the page, not just the shell', async ({ page }) => {
        const result = await render(page, ROUTE);

        expectHealthy(result, ROUTE);
        await expect(page.locator('.nebula-two-step')).toHaveCount(1);
    });

    /**
     * One heading, for the reason the passkey page records: the controller prepends the title and
     * a template that repeated it would put the phrase on screen twice. Counted across the whole
     * document and filtered to what is visible, because Magento's `.page-title` renders outside
     * `#container` and a scoped count could not fail.
     */
    test('the page names itself once', async ({ page }) => {
        await render(page, ROUTE);

        const visibleTitles = await page.evaluate(() =>
            [...document.querySelectorAll('h1, h2, h3')].filter(
                (h) => (h as HTMLElement).checkVisibility()
                    && (h.textContent || '').trim() === 'Two-step verification',
            ).length);

        expect(visibleTitles, 'The page shows its own title more than once.').toBe(1);
    });

    /**
     * A fresh administrator has no second factor, so the "off" state IS the page, and the offer to
     * set one up is the thing that must be there. If the state selection were inverted, this page
     * would show a QR code for a secret that does not exist.
     */
    test('an administrator with no second factor is offered one', async ({ page }) => {
        await render(page, ROUTE);

        await expect(page.locator('.nebula-two-step__state')).toHaveCount(1);
        await expect(page.locator('.nebula-two-step__status')).toContainText(
            'Two-step verification is off',
        );
        await expect(page.locator('.nebula-two-step__state form button')).toContainText(
            'Set up two-step verification',
        );
    });

    /**
     * Nothing here is a GET.
     *
     * The controllers refuse GET, which the unit contract test pins, but a template that emitted
     * `method="get"` would produce a page whose buttons silently do nothing, and no PHP test can
     * see that. Asserting on the rendered form is the only place the two halves meet.
     */
    test('every action on the page is a POST', async ({ page }) => {
        await render(page, ROUTE);

        const methods = await page.evaluate(() =>
            [...document.querySelectorAll('.nebula-two-step form')].map(
                (f) => (f as HTMLFormElement).method.toLowerCase()));

        expect(methods.length, 'The page rendered no form at all.').toBeGreaterThan(0);
        expect(new Set(methods), 'A form on this page would submit as GET.').toEqual(new Set(['post']));
    });

    /**
     * The module's stylesheet reaches this handle.
     *
     * Declared on `nebulapasskey_totp_index` and nowhere else, so a missing `<css>` node leaves
     * every `.nebula-two-step__*` class matching no rule while the page still returns 200 with all
     * its elements. The oracle is a computed value rather than the class attribute, for the reason
     * this package learned the hard way: 28 of its classes once matched nothing at all.
     */
    test('the two-step stylesheet is loaded on this handle', async ({ page }) => {
        await render(page, ROUTE);

        const marginTop = await page
            .locator('.nebula-two-step__state')
            .evaluate((el) => getComputedStyle(el).marginTop);

        expect(
            marginTop,
            'The state block has no margin, so .nebula-two-step__state matched no rule.',
        ).not.toBe('0px');
    });
});
