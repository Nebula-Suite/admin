import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';
import { expectMessage } from '../support/admin-messages';

/**
 * The Cache Management flush buttons. A flush only costs the next page load, so these run for
 * real, except Flush Static Files: it deletes pub/static under every spec running beside this one,
 * so its request is checked and answered here.
 */
const FLUSHES = [
    { button: 'Flush Magento Cache', route: 'flushSystem', message: 'The Magento cache storage has been flushed.' },
    { button: 'Flush Cache Storage', route: 'flushAll', message: 'You flushed the cache storage.', confirm: true },
    { action: 'Flush Catalog Images Cache', route: 'cleanImages', message: 'The image cache was cleaned.' },
    { action: 'Flush JavaScript/CSS Cache', route: 'cleanMedia', message: 'The JavaScript/CSS cache has been cleaned.' },
];

test.describe('Cache Management buttons', () => {
    test.describe.configure({ mode: 'serial' });

    test.beforeEach(async ({ page }) => {
        await page.goto(adminUrl('admin/cache/index'), { waitUntil: 'domcontentloaded' });
    });

    for (const flush of FLUSHES) {
        test(`${flush.button ?? flush.action} flushes`, async ({ page }) => {
            const button = flush.action
                ? page.locator('.nebula-action-row', { hasText: flush.action }).getByRole('link', { name: 'Flush' })
                : page.getByRole(flush.confirm ? 'button' : 'link', { name: flush.button, exact: true });
            const flushed = page.waitForResponse((response) => response.url().includes(`/cache/${flush.route}`));

            await button.click();
            if (flush.confirm) {
                await page.getByRole('dialog').getByRole('button', { name: /^(OK|Confirm|Flush.*)$/ }).click();
            }

            expect((await flushed).status()).toBeLessThan(400);
            await expectMessage(page, flush.message);
        });
    }

    test('Flush Static Files Cache requests the static file cleanup', async ({ page }) => {
        await page.route('**/cache/cleanStaticFiles/**', (route) => route.fulfill({ body: 'stubbed' }));
        const requested = page.waitForRequest((request) => request.url().includes('/cache/cleanStaticFiles'));

        await page.locator('.nebula-action-row', { hasText: 'Flush Static Files Cache' })
            .getByRole('link', { name: 'Flush' }).click();

        expect((await requested).method()).toBe('GET');
    });
});
