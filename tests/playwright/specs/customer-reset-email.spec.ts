import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';

/** Seeded by fixtures/seed.php. */
const EMAIL = 'nebula-playwright-reset@example.test';

test('confirming Send Reset Email sends the request and reports success', async ({ page }) => {
    await page.goto(adminUrl(`customer/index/?filters[email]=${encodeURIComponent(EMAIL)}`));
    const edit = page.locator('a[href*="customer/index/edit/id/"]').first();
    await edit.waitFor({ state: 'attached' });
    await expect(page.getByText(EMAIL).first()).toBeVisible();
    await page.goto((await edit.getAttribute('href'))!);

    // Never mail anybody else when the grid filter did not apply.
    await expect(page.getByRole('textbox', { name: 'Email *' })).toHaveValue(EMAIL);

    const link = page.locator('a[href*="customer/index/resetPassword"]');
    await page.getByText('Password & Security', { exact: true }).click();
    await link.click();

    const sent = page.waitForRequest(/customer\/index\/resetPassword/);
    await page.getByRole('button', { name: 'Send email', exact: true }).click();
    await sent;

    const success = page.getByText('The customer will receive an email with a link to reset password.');
    await expect(success.filter({ visible: true })).toHaveCount(1);
});
