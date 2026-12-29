import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Magento's redirect after a configuration save keeps only path parameters. A scope the switcher
 * puts anywhere else is lost there, and the next save then changes the default.
 */

const SECTION = 'admin/system_config/edit/section/general/';
const PHONE = '#general_store_information_phone';

/**
 * Shows the Store Information group on the open page.
 *
 * @param page the admin page
 */
async function showStoreInformation(page: Page): Promise<void> {
    const header = page.locator('#row_general_store_information .nebula-fieldset-title');
    await header.waitFor();
    if (!(await page.locator(PHONE).isVisible())) await header.click();
    await expect(page.locator(PHONE)).toBeVisible();
}

/**
 * Saves the page and waits for the page that comes back.
 *
 * @param page the admin page
 */
async function save(page: Page): Promise<void> {
    const reloaded = page.waitForResponse(
        (response) => response.request().method() === 'GET' && /system_config\/edit\//.test(response.url()),
    );
    await page.locator('#save').click();
    await reloaded;
    await page.waitForLoadState('load');
}

/**
 * Saves a phone number at the scope that is open.
 *
 * @param page the admin page
 * @param value the phone number
 */
async function savePhone(page: Page, value: string): Promise<void> {
    await showStoreInformation(page);
    await page.locator(`${PHONE}_inherit`).uncheck();
    await page.locator(PHONE).fill(value);
    await save(page);
}

/**
 * Puts the phone number of a scope back to its inherited value.
 *
 * @param page the admin page
 * @param param the scope parameter, website or store
 */
async function inheritPhone(page: Page, param: string): Promise<void> {
    await page.goto(adminUrl(`${SECTION}${param}/1/`));
    await showStoreInformation(page);
    await page.locator(`${PHONE}_inherit`).check();
    await save(page);
}

// The tests of one scope write the same field, so they cannot run side by side.
test.describe.configure({ mode: 'default' });

for (const [kind, param, item] of [
    ['website', 'website', '.nebula-menu__item--strong'],
    ['store view', 'store', '.nebula-menu__item--d2'],
]) {
    test(`a ${kind} stays selected through two configuration saves`, async ({ page }) => {
        await page.goto(adminUrl(SECTION));
        const current = page.locator('.nebula-scope-current');
        await page.locator('.nebula-scope-switcher > button').click();
        const choice = page.locator(`.nebula-scope-switcher button${item}[\\@click*="'${param}', '1'"]`);
        const name = (await choice.innerText()).trim();
        await choice.click();
        await expect(current).toHaveText(name);

        try {
            await savePhone(page, '111');
            await expect(current).toHaveText(name);
            await savePhone(page, '222');
            await expect(current).toHaveText(name);
            await showStoreInformation(page);
            await expect(page.locator(PHONE)).toHaveValue('222');
        } finally {
            await inheritPhone(page, param);
        }
    });

    test(`a ${kind} opened as a query parameter stays selected after a configuration save`, async ({ page }) => {
        await page.goto(adminUrl(`${SECTION}${param}/1/`));
        const current = page.locator('.nebula-scope-current');
        const name = (await current.innerText()).trim();

        try {
            await page.goto(adminUrl(`${SECTION}?${param}=1`));
            await expect(current).toHaveText(name);
            await savePhone(page, '333');
            await expect(current).toHaveText(name);
            await showStoreInformation(page);
            await expect(page.locator(PHONE)).toHaveValue('333');
        } finally {
            await inheritPhone(page, param);
        }
    });
}
