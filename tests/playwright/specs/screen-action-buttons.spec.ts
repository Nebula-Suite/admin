import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';
import { currentMessages, expectMessage } from '../support/admin-messages';

/** Buttons that act on their own screen: tier price rows, import validation, reports, store delete. */

test.describe('Screen action buttons', () => {
    // Admin success messages live in the one session, so a second test would take them.
    test.describe.configure({ mode: 'serial' });

    test('Add Tier Price adds a row and Remove takes it away', async ({ page }) => {
        await page.goto(adminUrl('catalog/product/new/set/4/type/simple'), { waitUntil: 'domcontentloaded' });
        const quantity = page.locator('[id^="nebula-tier-price-price-qty-"]');
        const add = page.getByRole('button', { name: 'Add Tier Price' });

        await page.getByText('Commerce', { exact: true }).click();
        await expect(quantity).toHaveCount(0);
        await add.click();
        await expect(quantity).toHaveCount(1);
        await page.getByRole('button', { name: 'Remove', exact: true }).click();
        await expect(quantity).toHaveCount(0);
    });

    test('Check Data validates an import file', async ({ page }) => {
        await page.goto(adminUrl('admin/import/index'), { waitUntil: 'domcontentloaded' });
        await page.locator('#nebula-import-entity').selectOption('customer');
        await page.locator('#nebula-import-behavior').selectOption({ index: 1 });
        await page.locator('#nebula-import-file').setInputFiles({
            name: 'customers.csv',
            mimeType: 'text/csv',
            buffer: Buffer.from('email,_website,_store,firstname,lastname,group_id\npw-import@example.com,base,default,Pw,Import,1\n'),
        });
        await page.getByRole('button', { name: 'Check Data' }).click();

        await expect(page.getByText('Validation Results')).toBeVisible();
        await expect(page.locator('.nebula-import__result')).toContainText(/Checked rows: 1, checked entities: 1, invalid rows: 0/);
        // Offered for a valid file. Not clicked, so the shop gains no customer.
        await expect(page.getByRole('button', { name: 'Import', exact: true })).toBeVisible();
    });

    test('Show Report loads the sales report for the chosen period', async ({ page }) => {
        await page.goto(adminUrl('reports/report_sales/sales'), { waitUntil: 'domcontentloaded' });
        const from = page.locator('#nebula-report-from');
        const to = page.locator('#nebula-report-to');
        await from.fill('2026-01-01');
        await to.fill('2026-01-31');
        const before = page.url();

        await page.getByRole('button', { name: 'Show Report' }).click();

        await expect(page).not.toHaveURL(before);
        await expect(from).toHaveValue('2026-01-01');
        await expect(to).toHaveValue('2026-01-31');
    });

    test('Delete removes a store', async ({ page }) => {
        const name = `Pw ${Date.now()}`;
        await page.goto(adminUrl('admin/system_store/newGroup'), { waitUntil: 'domcontentloaded' });
        const field = (id: string) => page.locator(`[id="nebula-field-group[${id}]"]`);
        await field('website_id').selectOption({ label: 'Main Website' });
        await field('name').fill(name);
        await field('code').fill(name.replace(' ', '_').toLowerCase());
        await field('root_category_id').selectOption({ index: 1 });
        await page.getByRole('button', { name: 'Save', exact: true }).click();
        await expectMessage(page, 'You saved the store');

        await page.getByRole('link', { name, exact: true }).click();
        await page.getByRole('button', { name: 'Delete Store', exact: true }).click();
        await page.getByRole('button', { name: 'Delete', exact: true }).click();

        await expect.poll(async () => (await currentMessages(page)).join(' '), { intervals: [100] })
            .toContain('You deleted the store');
        await expect(page.getByText(name, { exact: true })).toHaveCount(0);
    });
});
