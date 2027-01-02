import { test, expect, type Locator, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';
import { postDelete } from '../support/cleanup';

/**
 * The address dialog of the customer form (admin#26). The dialog only changes the page, the customer's
 * own Save stores the change, so every step is read back from a fresh page.
 */

/** @returns The card of the address on that street. */
const card = (page: Page, street: string): Locator =>
    page.locator('.nebula-option-card', { hasText: street });

const addButton = (page: Page): Locator =>
    page.getByRole('button', { name: 'Add Address' }).filter({ visible: true });

/** Fills the account fields of a new customer. */
async function newCustomer(page: Page, stamp: string): Promise<void> {
    await page.goto(adminUrl('customer/index/new'), { waitUntil: 'domcontentloaded' });
    await page.locator('#nebula-eav-firstname').fill('Pw');
    await page.locator('#nebula-eav-lastname').fill('Address');
    await page.locator('#nebula-eav-email').fill(`pw-address-${stamp}@example.com`);
    await page.locator('summary', { hasText: 'Account Settings' }).click();
    await page.locator('#nebula-eav-website_id').selectOption({ label: 'Main Website' });
    await page.locator('#nebula-eav-group_id').selectOption({ label: 'General' });
}

/** Adds an address in the dialog, which does not store it yet. */
async function addAddress(page: Page, street: string, postcode: string, billing = false): Promise<void> {
    await addButton(page).click();
    const dialog = page.getByRole('dialog', { name: 'Add Address' });
    const add = dialog.getByRole('button', { name: 'Add Address' });
    await dialog.getByLabel('First Name').fill('Pw');
    await dialog.getByLabel('Last Name').fill('Address');
    await dialog.getByLabel('Phone').fill('0123456789');
    await dialog.getByLabel('Street Address').fill(street);
    await dialog.getByLabel('City').fill('Utrecht');
    await dialog.getByLabel('ZIP/Postal Code').fill(postcode);
    await expect(add, 'a country is required').toBeDisabled();
    await dialog.getByLabel('Country').selectOption('NL');
    if (billing) await dialog.getByLabel('Set as Default Billing').check();
    await add.click();
    await expect(dialog).toBeHidden();
}

/** Changes the country, and the state when the country has them, of a stored address in the dialog. */
async function moveAddress(page: Page, street: string, country: string, state?: string): Promise<void> {
    await card(page, street).getByRole('button', { name: 'Edit', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Edit Address' });
    await dialog.getByLabel('Country').selectOption(country);
    if (state) await dialog.locator('#nebula-customer-address-region-id').selectOption({ label: state });
    await dialog.getByRole('button', { name: 'Update Address' }).click();
    await expect(dialog).toBeHidden();
}

/** Checks the country and state a stored address opens with. */
async function expectRegion(page: Page, street: string, country: string, state: string): Promise<void> {
    await card(page, street).getByRole('button', { name: 'Edit', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Edit Address' });
    await expect(dialog.getByLabel('Country')).toHaveValue(country);
    if (state) {
        await expect(dialog.locator('#nebula-customer-address-region-id option:checked')).toHaveText(state);
    } else {
        await expect(dialog.locator('#nebula-customer-address-region')).toHaveValue('');
    }
    await page.keyboard.press('Escape');
    // Closing renames the dialog to Add Address, so wait until only the page's own button is left.
    await expect(addButton(page)).toHaveCount(1);
}

const notice = (page: Page, text: string | RegExp): Locator =>
    page.getByLabel('Notifications').getByText(text);

/** Saves the customer and returns its id. */
async function save(page: Page): Promise<string> {
    await page.getByRole('button', { name: 'Save & Continue', exact: true }).first().click();
    await expect(notice(page, 'You saved the customer.')).toBeVisible();
    await expect(page).toHaveURL(/customer\/index\/edit\/id\/\d+/);

    return page.url().match(/\/id\/(\d+)/)![1];
}

/** Opens the customer with the Addresses section unfolded. */
async function openCustomer(page: Page, id: string): Promise<void> {
    await page.goto(adminUrl(`customer/index/edit/id/${id}/`), { waitUntil: 'domcontentloaded' });
    if (!(await addButton(page).count())) {
        await page.locator('summary', { hasText: /^\s*Addresses/ }).first().click();
    }
    await expect(addButton(page)).toBeVisible();
}

test('address changes in the dialog are stored with the customer', async ({ page }) => {
    test.setTimeout(180_000);
    const stamp = String(Date.now());
    const [first, second, third] = ['Eerste', 'Tweede', 'Derde'].map((name) => `${name}straat ${stamp}`);
    const billing = (street: string) => card(page, street).getByText('Default Billing', { exact: true });
    const shipping = (street: string) => card(page, street).getByText('Default Shipping', { exact: true });
    let id = '';

    try {
        await test.step('a new customer with two addresses', async () => {
            await newCustomer(page, stamp);
            await addAddress(page, first, '3511 AB', true);
            await addAddress(page, second, '3512 AB');
            id = await save(page);
            await openCustomer(page, id);

            await expect(card(page, first)).toContainText('3511 AB');
            await expect(card(page, second)).toContainText('3512 AB');
            await expect(billing(first)).toBeVisible();
            await expect(billing(second)).toBeHidden();
            await expect(shipping(first)).toBeHidden();
        });

        await test.step('edit one, move the default billing, set a default shipping', async () => {
            await card(page, second).getByRole('button', { name: 'Edit', exact: true }).click();
            const dialog = page.getByRole('dialog', { name: 'Edit Address' });
            await dialog.getByLabel('City').fill('Zwolle');
            await dialog.getByRole('button', { name: 'Update Address' }).click();
            await card(page, second).getByRole('button', { name: 'Set Billing' }).click();
            await card(page, first).getByRole('button', { name: 'Set Shipping' }).click();
            await save(page);
            await openCustomer(page, id);

            await expect(card(page, second)).toContainText('Zwolle');
            await expect(card(page, first)).toContainText('Utrecht');
            await expect(billing(second)).toBeVisible();
            await expect(billing(first)).toBeHidden();
            await expect(shipping(first)).toBeVisible();
        });

        await test.step('a save without an address change leaves them alone', async () => {
            await save(page);
            await openCustomer(page, id);

            await expect(page.locator('.nebula-option-card').filter({ hasText: stamp })).toHaveCount(2);
            await expect(billing(second)).toBeVisible();
            await expect(shipping(first)).toBeVisible();
        });

        for (const [country, state] of [['US', 'California'], ['US', 'Texas'], ['NL', ''], ['US', 'Ohio'], ['NL', '']]) {
            await test.step(`move an address to ${state || country}`, async () => {
                await moveAddress(page, second, country, state);
                await save(page);
                await openCustomer(page, id);

                await expectRegion(page, second, country, state);
            });
        }

        await test.step('remove one and add another', async () => {
            await card(page, first).getByRole('button', { name: /^Remove address/ }).click();
            await addAddress(page, third, '3513 AB');
            await save(page);
            await openCustomer(page, id);

            await expect(card(page, first)).toHaveCount(0);
            await expect(card(page, second)).toContainText('Zwolle');
            await expect(billing(second)).toBeVisible();
            await expect(billing(third)).toBeHidden();
            await expect(shipping(third)).toBeHidden();
        });

        await test.step('an address Magento refuses is reported and nothing is saved', async () => {
            await page.locator('#nebula-eav-firstname').fill('Changed');
            await addAddress(page, `Ongeldig ${stamp}`, '');
            await page.getByRole('button', { name: 'Save & Continue', exact: true }).first().click();

            await expect(notice(page, /The address of Pw Address was not saved: .*postcode/i)).toBeVisible();
            await expect(page.getByText('You saved the customer.')).toHaveCount(0);

            await openCustomer(page, id);
            await expect(card(page, `Ongeldig ${stamp}`)).toHaveCount(0);
            await expect(page.locator('#nebula-eav-firstname')).toHaveValue('Pw');
        });
    } finally {
        if (id) {
            await postDelete(page, `customer/index/delete/id/${id}/`, { id });
        }
    }
});
