import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * No admin page may render more than one visible `h1`.
 *
 * Nebula replaces Magento's page chrome rather than sitting inside it: the form shell draws its own
 * `nebula-page-title`, so Magento's `page.title` block has to be removed wherever a Nebula form
 * renders. Miss that and the page gets TWO visible headings about 75px apart, and nothing reports
 * it. It is not a crash, not a console error, and not visible to phpcs, phpstan or a unit test. It
 * survived until a render test counted the elements.
 *
 * On `nebula/taxrate/new` the two did not even agree: "New Tax Rate" above "Add New Tax Rate".
 *
 * The rule is asserted, not the fix. `InjectFormLayout` removes the title centrally for every
 * route-mounted form, and a form declared directly in layout XML has to say so in its own file;
 * this test does not care which mechanism a given page used, only that the result is one heading.
 *
 * Grids and dashboards keep Magento's `page.title` and render no Nebula title, which is equally
 * fine. One is the contract; which one is not.
 */

/** A spread of admin pages: route-mounted forms, layout-declared forms, grids, and a dashboard. */
const ROUTES = [
    // Route-mounted Nebula forms.
    'cms/page/new',
    'cms/block/new',
    'admin/user/new',
    'catalog/product_attribute/new',
    // Nebula forms declared in layout XML, which the central fix does not reach.
    'nebula/taxrate/new',
    'nebula/taxrule/new',
    'nebulasystem/variable/index',
    // Pro packages that declare their own admin pages, and so own this themselves.
    'nebula_menu/menu/index',
    'nebula_menu/menu/new',
    // The email template editor, which ships its own three admin pages. `nebulaemail/builder`
    // is here because it had NO h1 at all when it arrived: its page name lived in a decorative
    // span in the topbar, so a screen reader landing there got nothing and this spec — which is
    // the only thing that checks — did not cover the route. Fixed in builder.phtml on
    // 2026-08-24 and added here so it stays fixed.
    'nebulaemail/builder/',
    'nebulaemail/design/',
    // Grids and dashboards: Magento's title, no Nebula title.
    'cms/page/',
    'admin/dashboard',
];

for (const route of ROUTES) {
    test(`${route} renders exactly one visible h1`, async ({ page }) => {
        const optionalModule = route.startsWith('nebula_menu/')
            ? 'NEBULA_PRO_MENU_MANAGER'
            : ['nebulaemail/builder/', 'nebulaemail/design/'].includes(route)
                ? 'NEBULA_PRO_EMAIL_BLOCK_BUILDER'
                : null;
        test.skip(
            optionalModule !== null && process.env[optionalModule] !== '1',
            `Optional Pro package is absent; set ${optionalModule}=1 when installed.`,
        );
        const response = await page.goto(adminUrl(route), { waitUntil: 'domcontentloaded' });
        expect(response?.status(), `${route} did not return 200`).toBe(200);

        // Nebula titles are server-rendered, but the shell mounts Alpine after DOMContentLoaded.
        await page.waitForTimeout(1000);

        const headings = await page.evaluate(() =>
            Array.from(document.querySelectorAll('h1'))
                .filter((h) => (h as HTMLElement).checkVisibility())
                .map((h) => `${h.className || '(no class)'} => ${(h.textContent || '').trim()}`),
        );

        expect(
            headings,
            `${route} renders ${headings.length} visible h1 elements. A Nebula form draws its own `
            + `nebula-page-title, so Magento's page.title block must be removed on that handle:\n`
            + headings.map((h) => `  ${h}`).join('\n'),
        ).toHaveLength(1);
    });
}
