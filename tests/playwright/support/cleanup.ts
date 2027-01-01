import { expect, type Page } from '@playwright/test';
import { adminUrl } from './env';

/**
 * Posts an admin delete with the session's form key, for removing what a test created after it
 * failed half way. A record that is already gone is not an error.
 *
 * @param {Page} page The admin page, on any admin screen.
 * @param {string} route The delete route.
 * @param {Record<string, string>} params What the delete controller reads.
 * @returns {Promise<void>}
 */
export async function postDelete(page: Page, route: string, params: Record<string, string>): Promise<void> {
    await page.goto(adminUrl('admin/dashboard/'), { waitUntil: 'domcontentloaded' });
    const formKey = await page.evaluate(() => (window as unknown as { FORM_KEY: string }).FORM_KEY);
    const response = await page.request.post(adminUrl(route), { form: { form_key: formKey, ...params } });
    expect(response.ok(), `cleanup post to ${route}`).toBe(true);
}
