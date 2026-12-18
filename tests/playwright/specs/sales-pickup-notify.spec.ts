import { test, expect } from '@playwright/test';
import { execFileSync } from 'child_process';
import path from 'path';
import { adminUrl } from '../support/env';

/**
 * Notify Order is Ready for Pickup, the conditional row of admin#36 that only a store pickup order
 * shows. The seeded order is marked as pickup; the click must reach core's notifyPickup action,
 * which creates the shipment and returns to the order view.
 */

const FIXTURE = path.resolve(__dirname, '../fixtures/order-pickup.php');

/**
 * Runs the pickup fixture and returns its output.
 *
 * @param {string[]} args The fixture mode and its arguments.
 * @returns {string}
 */
function runFixture(args: string[]): string {
    return execFileSync('php', [FIXTURE, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });
}

test.describe('Notify Order is Ready for Pickup', () => {
    test.describe.configure({ mode: 'serial' });

    let snapshot = '';
    let orderId = 0;

    test.beforeAll(() => {
        snapshot = runFixture(['setup']).trim().split('\n').pop() ?? '';
        orderId = (JSON.parse(snapshot) as { orderId: number }).orderId;
    });

    test.afterAll(() => {
        runFixture(['teardown', snapshot]);
    });

    test('replaces Ship on a pickup order and notifies through core', async ({ page }) => {
        await page.goto(adminUrl(`sales/order/view/order_id/${orderId}/`), { waitUntil: 'domcontentloaded' });

        await expect(page.getByRole('link', { name: 'Ship', exact: true }), 'core drops Ship for pickup orders').toHaveCount(0);
        const notify = page.getByRole('button', { name: 'Notify Order is Ready for Pickup' });
        await expect(notify).toBeVisible();

        await notify.click();
        await page.getByRole('dialog').getByRole('button', { name: 'Notify customer' }).click();

        await page.waitForURL(new RegExp(`sales/order/view/order_id/${orderId}/`));
        await expect(page.getByLabel('Notifications').getByText('The customer has been notified and shipment created.')).toBeVisible();
        await expect(page.getByRole('button', { name: 'Notify Order is Ready for Pickup' })).toBeVisible();
    });
});
