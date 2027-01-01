import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * The preview pages fill their iframe by submitting a form. Core does that from RequireJS, which
 * Nebula does not load, so a preview opened by its address stayed blank. Ids come from
 * `fixtures/seed.php`.
 */
const previews = [
    {
        name: 'email template',
        route: 'admin/email_template/preview/id',
        id: process.env.EMAIL_TEMPLATE_ID,
        body: 'Seeded email body for the preview test.',
    },
    {
        name: 'newsletter template',
        route: 'newsletter/template/preview/id',
        id: process.env.NEWSLETTER_TEMPLATE_ID,
        body: 'Seeded newsletter body for the preview test.',
    },
];

for (const preview of previews) {
    test(`${preview.name} preview opened by address shows the template`, async ({ page }) => {
        expect(preview.id, 'seed.php prints the template ids').toBeTruthy();

        await page.goto(adminUrl(`${preview.route}/${preview.id}/`));

        await expect(page.frameLocator('#preview_iframe').locator('body')).toContainText(preview.body);
    });
}
