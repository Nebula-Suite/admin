import { expect, test } from '@playwright/test';
import { adminUrl } from '../support/env';

/** Nebula-Suite/admin#193: the preview shows the email as sent, without the admin's styles. */
test('email template preview is the email document alone', async ({ page }) => {
    await page.goto(adminUrl('admin/email_template/'));
    await page.evaluate((action) => {
        const form = document.createElement('form');
        form.method = 'post';
        form.action = action;
        const fields = { form_key: (window as unknown as { FORM_KEY: string }).FORM_KEY, type: '2', text: '<h1>Heading</h1>' };
        for (const [name, value] of Object.entries(fields)) {
            const input = document.createElement('input');
            input.name = name;
            input.value = value;
            form.append(input);
        }
        document.body.append(form);
        form.submit();
    }, adminUrl('admin/email_template/popup/'));

    const heading = page.getByRole('heading', { name: 'Heading', level: 1 });
    await expect(heading).toBeVisible();
    await expect(page).toHaveTitle('Email Preview');
    await expect(page.locator('link[rel="stylesheet"], style, script')).toHaveCount(0);
    await expect(heading).toHaveCSS('font-size', '32px');
});
