import { test, expect, type Locator } from '@playwright/test';
import { adminUrl } from '../support/env';
import { postDelete } from '../support/cleanup';

/**
 * Upload file on a downloadable product's links and samples (admin#26). Core had one Upload Files
 * button per table, Nebula uploads on the row. Each stored file is downloaded again after the save.
 *
 * Needs "Use Tabbed Edit Layouts" on, like product-hidden-tab-save.spec.ts.
 */

/**
 * Picks a text file in one Upload file control and waits until the row names it.
 *
 * @param {Locator} picker The fieldset around the control.
 * @param {string} name The file name without its extension.
 * @returns {Promise<void>}
 */
async function upload(picker: Locator, name: string): Promise<void> {
    await picker.locator('input[type="file"]')
        .setInputFiles({ name: `${name}.txt`, mimeType: 'text/plain', buffer: Buffer.from(`content of ${name}`) });
    await expect(picker.getByText(`${name}.txt`).filter({ visible: true })).toBeVisible();
}

/**
 * Downloads the file a row links to.
 *
 * @param {Locator} picker The fieldset around the control.
 * @param {string} name The file name without its extension.
 * @returns {Promise<void>}
 */
async function expectStored(picker: Locator, name: string): Promise<void> {
    const url = await picker.getByRole('link', { name: `${name}.txt` }).getAttribute('href');
    const response = await picker.page().request.get(url!);
    expect(await response.text()).toBe(`content of ${name}`);
}

test('files uploaded on a link, its sample and a sample are stored with the product', async ({ page }) => {
    const stamp = String(Date.now());
    const links = page.locator('[data-downloadable-sort="links"]');
    const samples = page.locator('[data-downloadable-sort="samples"]');
    const pickers = {
        [`pw-link-${stamp}`]: links.getByRole('group', { name: 'Download', exact: true }),
        [`pw-linksample-${stamp}`]: links.getByRole('group', { name: 'Sample', exact: true }),
        [`pw-sample-${stamp}`]: samples.getByRole('group', { name: 'Sample', exact: true }),
    };
    let id = '';

    try {
        await page.goto(adminUrl('catalog/product/new/set/4/type/downloadable/'), { waitUntil: 'domcontentloaded' });
        await page.locator('#nebula-eav-name').fill(`Pw files ${stamp}`);
        await page.locator('#nebula-eav-sku').fill(`pw-files-${stamp}`);
        await page.locator('.nebula-tab', { hasText: 'Commerce' }).click();
        await page.locator('#nebula-eav-price').fill('12');
        await page.locator('summary', { hasText: 'Downloadable Information' }).click();

        await page.getByRole('button', { name: 'Add Link', exact: true }).click();
        await links.getByLabel('Link title').fill('Pw link');
        await page.getByRole('button', { name: 'Add Sample', exact: true }).click();
        await samples.getByLabel('Sample title').fill('Pw sample');
        for (const [name, picker] of Object.entries(pickers)) {
            await upload(picker, name);
        }

        await page.locator('button[data-nebula-save-action]').first().click();
        await expect(page).toHaveURL(/catalog\/product\/edit\/id\/\d+/);
        id = page.url().match(/\/id\/(\d+)/)![1];

        await page.goto(adminUrl(`catalog/product/edit/id/${id}/`), { waitUntil: 'domcontentloaded' });
        await page.locator('.nebula-tab', { hasText: 'Commerce' }).click();
        await page.locator('summary', { hasText: 'Downloadable Information' }).click();
        for (const [name, picker] of Object.entries(pickers)) {
            await expectStored(picker, name);
        }
    } finally {
        if (id) {
            await postDelete(page, `nebula/product/delete/id/${id}/`, { id });
        }
    }
});
