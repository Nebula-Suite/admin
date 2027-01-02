import { execFileSync } from 'child_process';
import * as path from 'path';
import { test, expect, type Locator, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Insert Widget in the editor toolbar and the record choosers inside it. Insert Widget is a modal
 * <dialog>, so a chooser that is not one itself opens behind it, out of reach of mouse and keyboard.
 */

const FIXTURE = path.resolve(__dirname, '../fixtures/chooser-records.php');

const choosers = [
    { record: 'page', type: 'Magento\\Cms\\Block\\Widget\\Page\\Link', title: 'Select CMS Page', value: /page_id=(?:&quot;|")\d+/ },
    { record: 'block', type: 'Magento\\Cms\\Block\\Widget\\Block', title: 'Select CMS Static Block', value: /block_id=(?:&quot;|")\d+/ },
    { record: 'product', type: 'Magento\\Catalog\\Block\\Product\\Widget\\Link', title: 'Select Product', value: /id_path=(?:&quot;|")product\/\d+/ },
    { record: 'category', type: 'Magento\\Catalog\\Block\\Category\\Widget\\Link', title: 'Select Category', value: /id_path=(?:&quot;|")category\/\d+/ },
];

/**
 * Opens the widget dialog from the editor of a new CMS block.
 *
 * @param {Page} page The admin page.
 * @param {string} type The widget class to choose.
 * @returns {Promise<{host: Locator, dialog: Locator, insert: Locator}>}
 */
async function openPicker(page: Page, type: string): Promise<{ host: Locator; dialog: Locator; insert: Locator }> {
    await page.goto(adminUrl('cms/block/new/'), { waitUntil: 'domcontentloaded' });
    await page.getByRole('navigation', { name: 'Section Tabs' })
        .getByRole('button', { name: 'Content', exact: true }).click();
    const host = page.locator('[x-data*="nebulaField_quill"]').first();
    await host.locator('button.ql-widget').click();

    const dialog = page.getByRole('dialog', { includeHidden: true }).filter({ hasText: 'Widget Type' });
    const insert = dialog.getByRole('button', { name: 'Insert Widget', exact: true });
    await expect(insert).toBeDisabled();
    await dialog.locator('#nebula-directive-widget-type').selectOption(type);

    return { host, dialog, insert };
}

/**
 * The values of every control of the editor, where the directive ends up.
 *
 * @param {Locator} host The editor field.
 * @returns {Promise<string>}
 */
function content(host: Locator): Promise<string> {
    return host.evaluate((element) => [...element.querySelectorAll('input, textarea')]
        .map((control) => (control as HTMLInputElement).value).join(' '));
}

// The fixture is shared, so this file stays in one worker.
test.describe.configure({ mode: 'default' });

test.beforeAll(() => {
    execFileSync('php', [FIXTURE, 'setup']);
});

test.afterAll(() => {
    execFileSync('php', [FIXTURE, 'teardown']);
});

test('Insert Widget puts the chosen widget in the content', async ({ page }) => {
    const { host, dialog, insert } = await openPicker(page, 'Magento\\Catalog\\Block\\Product\\Widget\\NewWidget');
    await insert.click();

    await expect(dialog).toBeHidden();
    await expect.poll(() => content(host)).toContain('{{widget type=');
});

for (const { record, type, title, value } of choosers) {
    test(`a ${record} picked in the chooser ends up in the inserted widget`, async ({ page }) => {
        const { host, dialog, insert } = await openPicker(page, type);
        await dialog.getByRole('button', { name: 'Pick…' }).click();

        const chooser = page.getByRole('dialog', { name: title });
        await chooser.locator('tbody tr[tabindex]').first().click();

        await expect(chooser).toBeHidden();
        await expect(dialog.getByRole('button', { name: 'Change…' })).toBeFocused();
        await insert.click();
        await expect(dialog).toBeHidden();
        await expect.poll(() => content(host)).toMatch(value);
    });

    test(`the ${record} chooser works from the keyboard and Escape closes only the chooser`, async ({ page }) => {
        const { dialog } = await openPicker(page, type);
        const pick = dialog.getByRole('button', { name: 'Pick…' });
        await pick.focus();
        await page.keyboard.press('Enter');

        const chooser = page.getByRole('dialog', { name: title });
        await expect(chooser.getByRole('textbox')).toBeFocused();
        await page.keyboard.press('Escape');
        await expect(chooser).toBeHidden();
        await expect(dialog).toBeVisible();
        await expect(pick).toBeFocused();

        await page.keyboard.press('Enter');
        const row = chooser.locator('tbody tr[tabindex]').first();
        await expect(row).toBeVisible();
        await expect(chooser.getByRole('textbox')).toBeFocused();
        await expect.poll(async () => {
            await page.keyboard.press('Tab');
            return row.evaluate((element) => element === document.activeElement);
        }).toBe(true);
        await page.keyboard.press('Enter');
        await expect(chooser).toBeHidden();
        await expect(dialog.getByRole('button', { name: 'Change…' })).toBeFocused();
    });
}

test('the page chooser opens and picks on the widget form', async ({ page }) => {
    await page.goto(adminUrl('admin/widget_instance/new'), { waitUntil: 'domcontentloaded' });
    await page.locator('#nebula-widget-instance-type').selectOption('Magento\\Cms\\Block\\Widget\\Page\\Link');
    // The parameters stay locked until a theme is chosen as well.
    await page.locator('#nebula-widget-theme').selectOption({ index: 1 });
    await page.locator('#nebula-widget-title').fill('Nebula Playwright Chooser');
    const pick = page.getByRole('button', { name: 'Pick…' }).first();
    await pick.click();

    const chooser = page.getByRole('dialog', { name: 'Select CMS Page' });
    await page.keyboard.press('Escape');
    await expect(chooser).toBeHidden();
    await expect(pick).toBeFocused();

    await pick.click();
    const row = chooser.locator('tbody tr[tabindex]').first();
    const urlKey = (await row.locator('td').nth(1).innerText()).trim();
    await row.click();
    await expect(chooser).toBeHidden();
    await expect(page.getByText(`(${urlKey})`).first()).toBeVisible();

    // The chooser sits inside the widget form, which is complete by now, so Enter could save it.
    await expect(page.getByRole('button', { name: 'Save', exact: true })).toBeEnabled();
    let saves = 0;
    await page.route(/widget_instance\/save/, (route) => {
        saves += 1;
        return route.abort();
    });
    await page.getByRole('button', { name: 'Change…' }).first().click();
    await chooser.getByRole('textbox').fill(urlKey);
    await page.keyboard.press('Enter');
    await expect(row).toBeVisible();
    await page.waitForTimeout(500);
    expect(saves).toBe(0);
});
