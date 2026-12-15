import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * The Validate VAT Number button under Stores > Configuration > General > Store Information.
 * Its unit test passed while the served button was dead twice over: the
 * config fieldset re-parses vendor field HTML and libxml dropped `@click.prevent`, and nothing
 * showed the button because Nebula removes core's config js.phtml. Only a real click on the
 * served page catches either.
 *
 * The validate POST is answered here, so the spec never reaches the EU VIES service.
 */

const COUNTRY = '#general_store_information_country_id';
const VAT = '#general_store_information_merchant_vat_number';
const BUTTON = '#general_store_information_validate_vat_number';

/**
 * Opens the General section with the Store Information group expanded.
 *
 * @param page the admin page
 */
async function openStoreInformation(page: Page): Promise<void> {
    await page.goto(adminUrl('admin/system_config/edit/section/general/'));
    const country = page.locator(COUNTRY);
    const header = page.locator('#row_general_store_information .nebula-fieldset-title');
    await header.waitFor();
    if (!(await country.isVisible())) {
        await header.click();
    }
    await expect(country).toBeVisible();
}

test('the VAT button shows for an EU country and hides outside the EU', async ({ page }) => {
    await openStoreInformation(page);
    const button = page.locator(BUTTON);

    for (const code of ['NL', 'DE', 'AT', 'FR']) {
        await page.selectOption(COUNTRY, code);
        await expect(button, `button for ${code}`).toBeVisible();
    }

    await page.selectOption(COUNTRY, 'US');
    await expect(button).toBeHidden();
});

test('a real click on the VAT button posts country and number and prints the answer', async ({ page }) => {
    await openStoreInformation(page);

    let body = '';
    await page.route('**/system_config_validatevat/validate/**', async (route) => {
        body = route.request().postData() ?? '';
        await route.fulfill({ json: { valid: 1, message: 'VAT Number is valid.' } });
    });

    await page.selectOption(COUNTRY, 'NL');
    await page.fill(VAT, 'NL123456789B01');
    await page.locator(BUTTON).click();

    await expect(page.locator('#validation_result')).toHaveText('VAT Number is valid.');
    const params = new URLSearchParams(body);
    expect(params.get('country')).toBe('NL');
    expect(params.get('vat')).toBe('NL123456789B01');
    expect(params.get('form_key')).toBeTruthy();
});
