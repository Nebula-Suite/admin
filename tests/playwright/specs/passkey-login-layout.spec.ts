import { test, expect, Page } from '@playwright/test';
import { env } from '../support/env';

/**
 * The storefront sign-in form, which `module-nebula-passkey` owns outright.
 *
 * Three earlier attempts arranged this from outside core's template, with `order`, with
 * `display: contents` on the toolbar, and with a flex fieldset. Each fixed one relationship and
 * broke another, because two of the things being arranged are not addressable from outside: core
 * renders "* Required Fields" as `content: attr(data-hasrequired)`, and it wraps Sign In and
 * Forgot Your Password in one box. The module renders the form now. That is a real cost — the form
 * no longer tracks Magento's — and these tests are what makes the cost worth paying, because they
 * fail if the arrangement drifts rather than leaving it to be noticed in a screenshot.
 *
 * What is asserted, at a wide and a narrow width:
 *
 *     Show Password                 * Required Fields     one row, the note right-aligned
 *     [Sign In]  or  [Sign in with a passkey]             one row, equal gaps
 *     Forgot Your Password?                               its own line, left aligned
 */
test.use({ storageState: { cookies: [], origins: [] } });

interface Box { x: number; y: number; w: number; h: number }

interface Layout {
    signIn: Box;
    divider: Box;
    passkey: Box;
    forgot: Box;
    showPassword: Box;
    required: Box;
    fieldset: Box;
    errorVisible: boolean;
}

async function layout(page: Page, width: number): Promise<Layout> {
    await page.setViewportSize({ width, height: 900 });
    await page.goto(`${env.baseUrl}/customer/account/login`, { waitUntil: 'domcontentloaded' });

    // The passkey button ships hidden and the script reveals it once the browser proves it can do
    // WebAuthn, so waiting for it also proves the progressive-enhancement path still runs.
    await expect(page.locator('[data-passkey-submit]')).toBeVisible();

    /*
     * Everything below measures the form THIS MODULE renders, and a theme is allowed to render its
     * own instead. On the Nft storefront it does: the theme declares `customer_form_login`
     * with its own template, which wins over the module's `referenceBlock template=`, and that
     * template renders `form_additional_info` itself — so the passkey button is present and
     * correctly placed while `.nebula-login`, `#send2`, `.actions-toolbar` and the
     * `data-hasrequired` note are all absent by design.
     *
     * That is a supported configuration and not a regression, so it skips rather than fails. The
     * arrangement is still covered there, by the computed-style assertions in
     * passkey-storefront.spec.ts. Only an install where the module owns the form can check the
     * geometry the module is responsible for, and this is how such an install is recognised.
     */
    const moduleOwnsForm = await page.locator('.nebula-login').count() > 0;
    test.skip(
        !moduleOwnsForm,
        'The active theme renders its own login form, so this module\'s form geometry does not '
        + 'apply. Covered by passkey-storefront.spec.ts on such a theme.',
    );

    return page.evaluate(() => {
        // Magento also ships a hidden authentication popup carrying `.form-login`, and every rect
        // it answers is zero. `.nebula-login` is on the form this module renders, so there is no
        // ambiguity left to get wrong.
        const form = document.querySelector('.nebula-login');
        if (form === null) { throw new Error('the module is not rendering the login form'); }

        const box = (selector: string): Box => {
            const el = form.querySelector(selector);
            if (el === null) { throw new Error(`no element matched ${selector}`); }
            const b = el.getBoundingClientRect();

            return { x: b.x, y: b.y, w: b.width, h: b.height };
        };

        const error = form.querySelector('[data-passkey-error]');

        return {
            signIn: box('#send2'),
            divider: box('.nebula-passkey-login-frontend-divider'),
            passkey: box('[data-passkey-submit]'),
            forgot: box('.nebula-login-secondary .action.remind'),
            showPassword: box('.field.choice'),
            required: box('.nebula-login-required'),
            fieldset: box('.fieldset.login'),
            errorVisible: error !== null && error.getBoundingClientRect().height > 0,
        };
    });
}

const centre = (b: Box): number => b.y + b.h / 2;

for (const width of [1280, 375]) {
    test.describe(`at ${width}px`, () => {
        test('the two ways in share a row, spaced equally either side of "or"', async ({ page }) => {
            const { signIn, divider, passkey } = await layout(page, width);

            expect(Math.abs(centre(divider) - centre(signIn)), 'the divider is off the row')
                .toBeLessThan(4);
            expect(Math.abs(centre(passkey) - centre(signIn)), 'the two buttons are on different rows')
                .toBeLessThan(4);

            // Sign In reads first: it completes the form above it, and the passkey is the
            // alternative offered against it.
            expect(passkey.x).toBeGreaterThan(signIn.x);

            // The gaps either side of "or" have to MATCH, which is the whole reason both sit in one
            // flex row under a single `gap` rather than carrying a margin each.
            const before = divider.x - (signIn.x + signIn.w);
            const after = passkey.x - (divider.x + divider.w);
            expect(before, 'the buttons are touching').toBeGreaterThan(4);
            expect(Math.abs(before - after), `uneven: ${before} before "or", ${after} after`)
                .toBeLessThan(2);
        });

        test('Forgot Your Password is below the actions and aligned with them', async ({ page }) => {
            const { signIn, passkey, forgot } = await layout(page, width);

            expect(forgot.y, 'Forgot Your Password is still on the actions row')
                .toBeGreaterThan(signIn.y + signIn.h - 1);
            expect(forgot.y).toBeGreaterThan(passkey.y + passkey.h - 1);

            // Left aligned with Sign In rather than centred or trailing the row above.
            expect(Math.abs(forgot.x - signIn.x), 'Forgot Your Password does not line up with Sign In')
                .toBeLessThan(2);
        });

        test('the required-fields note sits with the fields, right-aligned', async ({ page }) => {
            const { showPassword, required, signIn, fieldset } = await layout(page, width);

            // Same row as Show Password, which is the last thing about the fields...
            expect(Math.abs(centre(required) - centre(showPassword)), 'the note left the field row')
                .toBeLessThan(6);

            // ...above the actions rather than among them...
            expect(required.y + required.h).toBeLessThanOrEqual(signIn.y);

            // ...and pushed to the far edge, not merely sitting after Show Password. Asserting only
            // "after Show Password" passed with the push removed, because source order puts it
            // there anyway; the right edge is what the layout is actually claiming.
            expect(
                (fieldset.x + fieldset.w) - (required.x + required.w),
                'the note is not right-aligned to the form',
            ).toBeLessThan(4);
        });

        test('the error region stays out of the layout until there is an error', async ({ page }) => {
            const { errorVisible } = await layout(page, width);

            // It carries Luma's `.message.error`, so when it does render it is a full-width pink
            // bar. An empty one shipped on every visit once, and it covered the Show Password
            // control; it came back the moment the rule hiding it was deleted by accident.
            expect(errorVisible, 'an empty error bar is taking up space in the form').toBe(false);
        });
    });
}
