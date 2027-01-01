import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Changing the country on a config page reloads the region field. Core does this from
 * `system/config/js.phtml`, which Nebula removes with the rest of the require() riders, so the
 * region stayed whatever the previous country left behind.
 */

const COUNTRY = '#general_store_information_country_id';
const REGION = '#general_store_information_region_id';
const ORIGIN_COUNTRY = '#shipping_origin_country_id';
const ORIGIN_REGION = '#shipping_origin_region_id';
const TAX_COUNTRY = '#tax_defaults_country';
const TAX_REGION = '#tax_defaults_region';
/** Core's region_id for California. */
const CALIFORNIA = '12';

// A test can end while a routed request is still in flight, which would fail it.
test.afterEach(async ({ page }) => {
    await page.unrouteAll({ behavior: 'ignoreErrors' });
});

/**
 * Serves the page with the country and region saved as US and California, which the test
 * database never has, so the load-time state does not depend on what an earlier run saved.
 *
 * @param page the admin page
 * @param countryId id of the country select
 * @param regionId id of the region text box
 */
async function storeUsCalifornia(page: Page, countryId: string, regionId: string): Promise<void> {
    await page.route(/system_config\/edit\/section\//, async (route) => {
        if (route.request().resourceType() !== 'document') return route.continue();
        const response = await route.fetch();
        const body = (await response.text())
            .replace(
                new RegExp(`(<select[^>]*id="${countryId}"[\\s\\S]*?</select>)`),
                (select) => select.replace(/ selected="selected"/g, '').replace('<option value="US"', '<option value="US" selected="selected"'),
            )
            .replace(
                new RegExp(`(<input[^>]*id="${regionId}"[^>]*?) value="[^"]*"`),
                `$1 value="${CALIFORNIA}"`,
            );
        await route.fulfill({ response, body });
    });
}

/**
 * Opens the General section with the Store Information group expanded.
 *
 * @param page the admin page
 */
async function openStoreInformation(page: Page): Promise<void> {
    await page.goto(adminUrl('admin/system_config/edit/section/general/'));
    const header = page.locator('#row_general_store_information .nebula-fieldset-title');
    await header.waitFor();
    if (!(await page.locator(COUNTRY).isVisible())) {
        await header.click();
    }
    await expect(page.locator(COUNTRY)).toBeVisible();
}

test('changing the country swaps the region options', async ({ page }) => {
    await openStoreInformation(page);

    await page.selectOption(COUNTRY, 'US');
    await expect(page.locator(`select${REGION}`)).toBeVisible();
    await expect(page.locator(`${REGION} option[value]`, { hasText: 'California' })).toHaveCount(1);
    await expect(page.locator(`${REGION} option`, { hasText: 'Bayern' })).toHaveCount(0);

    await page.selectOption(COUNTRY, 'DE');
    await expect(page.locator(`${REGION} option`, { hasText: 'Bayern' })).toHaveCount(1);
    await expect(page.locator(`${REGION} option`, { hasText: 'California' })).toHaveCount(0);
});

test('a country without regions turns the region into a text box', async ({ page }) => {
    await openStoreInformation(page);

    await page.selectOption(COUNTRY, 'US');
    await expect(page.locator(`select${REGION}`)).toBeVisible();

    await page.selectOption(COUNTRY, 'NL');
    await expect(page.locator(`input${REGION}`)).toBeVisible();
    await expect(page.locator(`select${REGION}`)).toHaveCount(0);
});

test('a saved country opens with its regions and the saved one selected', async ({ page }) => {
    await storeUsCalifornia(page, 'general_store_information_country_id', 'general_store_information_region_id');
    await openStoreInformation(page);

    await expect(page.locator(`select${REGION}`)).toBeVisible();
    await expect(page.locator(`${REGION} option[value="${CALIFORNIA}"]`)).toHaveCount(1);
    await expect(page.locator(REGION)).toHaveValue(CALIFORNIA);
    await expect(page.locator(`${REGION} option`, { hasText: 'Bayern' })).toHaveCount(0);
});

test('shipping origin gets the same region reload', async ({ page }) => {
    await storeUsCalifornia(page, 'shipping_origin_country_id', 'shipping_origin_region_id');
    await page.goto(adminUrl('admin/system_config/edit/section/shipping/'));
    const header = page.locator('#row_shipping_origin .nebula-fieldset-title');
    await header.waitFor();
    if (!(await page.locator(ORIGIN_COUNTRY).isVisible())) await header.click();

    await expect(page.locator(`select${ORIGIN_REGION}`)).toHaveValue(CALIFORNIA);

    await page.locator(`${ORIGIN_COUNTRY}_inherit`).uncheck();
    await expect(page.locator(ORIGIN_REGION)).toBeEnabled();
    await page.selectOption(ORIGIN_COUNTRY, 'DE');
    await expect(page.locator(`${ORIGIN_REGION} option`, { hasText: 'Bayern' })).toHaveCount(1);
    await expect(page.locator(`${ORIGIN_REGION} option`, { hasText: 'California' })).toHaveCount(0);
});

test('unticking the country inherit box frees the region and postcode ones too', async ({ page }) => {
    await page.goto(adminUrl('admin/system_config/edit/section/general/website/1/'));
    const header = page.locator('#row_general_store_information .nebula-fieldset-title');
    await header.waitFor();
    if (!(await page.locator(COUNTRY).isVisible())) await header.click();

    const inherit = (field: string) => page.locator(`#general_store_information_${field}_inherit`);
    await expect(inherit('country_id')).toBeChecked();
    await expect(inherit('region_id')).toBeChecked();
    await expect(page.locator(REGION)).toBeDisabled();

    await inherit('country_id').uncheck();
    await expect(inherit('region_id')).not.toBeChecked();
    await expect(inherit('postcode')).not.toBeChecked();
    await expect(page.locator(REGION)).toBeEnabled();
});

test('the tax default region follows the tax default country', async ({ page }) => {
    await page.goto(adminUrl('admin/system_config/edit/section/tax/'));
    const header = page.locator('#row_tax_defaults .nebula-fieldset-title');
    await header.waitFor();
    if (!(await page.locator(TAX_COUNTRY).isVisible())) await header.click();

    await page.locator(`${TAX_COUNTRY}_inherit`).uncheck();
    await page.locator(`${TAX_REGION}_inherit`).uncheck();
    await page.selectOption(TAX_COUNTRY, 'US');
    await expect(page.locator(`${TAX_REGION} option`, { hasText: 'California' })).toHaveCount(1);
    await expect(page.locator(`${TAX_REGION} option`, { hasText: 'Bayern' })).toHaveCount(0);

    await page.selectOption(TAX_COUNTRY, 'DE');
    await expect(page.locator(`${TAX_REGION} option`, { hasText: 'Bayern' })).toHaveCount(1);
    await expect(page.locator(`${TAX_REGION} option`, { hasText: 'California' })).toHaveCount(0);

    await page.selectOption(TAX_COUNTRY, 'NL');
    await expect(page.locator(`${TAX_REGION} option`)).toHaveCount(1);
    await expect(page.locator(TAX_REGION)).toHaveValue('0');
});
