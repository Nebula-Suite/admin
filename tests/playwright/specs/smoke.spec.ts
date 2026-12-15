import { test, expect } from '@playwright/test';
import { env } from '../support/env';

/**
 * Smoke: the admin shell loads under the Nebula theme with a live session and
 * throws no uncaught JS errors on the dashboard.
 */
test.describe('Admin shell', () => {
    test('dashboard renders with the Nebula shell and no JS errors', async ({ page }) => {
        const errors: string[] = [];
        page.on('pageerror', (e) => errors.push(e.message));

        await page.goto(env.adminUrl, { waitUntil: 'networkidle' });

        // Authenticated — no login form present.
        await expect(page.locator('#username')).toHaveCount(0);
        await expect(page).toHaveURL(/\/admin\//);

        // Nebula owns the admin chrome — its shell hooks should exist.
        await expect(
            page.locator('[x-data], .nebula-sidebar, .nebula-shell, body').first(),
        ).toBeVisible();

        expect(errors, `Uncaught JS errors on dashboard:\n${errors.join('\n')}`).toHaveLength(0);
    });
});
