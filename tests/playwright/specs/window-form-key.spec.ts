import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Third-party admin JS and specs written for the stock admin read `window.FORM_KEY` to build POST
 * bodies. An undefined key makes Magento reject the POST and redirect to the dashboard, which
 * fetch follows to a 200, so the caller sees success and nothing happened.
 */
test('window.FORM_KEY equals the form_key input on an admin page', async ({ page }) => {
    await page.goto(adminUrl('cms/page/new'));

    const keys = await page.evaluate(() => ({
        global: (window as unknown as { FORM_KEY?: string }).FORM_KEY,
        input: document.querySelector<HTMLInputElement>('input[name="form_key"]')?.value,
    }));

    expect(keys.input).toBeTruthy();
    expect(keys.global).toBe(keys.input);
});
