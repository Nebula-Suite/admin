import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';
import { currentMessages } from '../support/admin-messages';
import { postDelete } from '../support/cleanup';

/**
 * The Delete button of the Nebula edit forms. Each case makes its own record through the new page,
 * deletes it with the button and proves the edit page no longer finds it.
 */

interface Entity {
    name: string;
    /** The new page. */
    create: string;
    /** The route the Delete button posts to, for cleanup after a failed run. */
    remove: string;
    /** The field that proves which record is open. */
    probe: string;
    /**
     * Fills what the form requires.
     *
     * @param {Page} page The admin page, on the new form.
     * @param {string} stamp Unique text for names and codes.
     * @returns {Promise<void>}
     */
    fill: (page: Page, stamp: string) => Promise<void>;
}

/**
 * One form field, by the name the form gives it.
 *
 * @param {Page} page The admin page.
 * @param {string} name The field name.
 * @returns {import('@playwright/test').Locator}
 */
function field(page: Page, name: string) {
    return page.locator(`[id="nebula-field-${name}"], [id="${name}"]`).first();
}

/**
 * Types each value into the field of that name.
 *
 * @param {Page} page The admin page.
 * @param {Record<string, string>} values Field name to value.
 * @returns {Promise<void>}
 */
async function type(page: Page, values: Record<string, string>): Promise<void> {
    for (const [name, value] of Object.entries(values)) {
        await field(page, name).fill(value);
    }
}

const entities: Entity[] = [
    {
        name: 'CMS page',
        create: 'cms/page/new',
        remove: 'cms/page/delete',
        probe: 'title',
        fill: (page, stamp) => type(page, { title: `Pw ${stamp}`, identifier: `pw-${stamp}` }),
    },
    {
        name: 'CMS block',
        create: 'cms/block/new',
        remove: 'cms/block/delete',
        probe: 'title',
        fill: (page, stamp) => type(page, { title: `Pw ${stamp}`, identifier: `pw-${stamp}` }),
    },
    {
        name: 'customer group',
        create: 'customer/group/new',
        remove: 'customer/group/delete',
        probe: 'code',
        fill: (page, stamp) => type(page, { code: `Pw ${stamp}` }),
    },
    {
        name: 'search term',
        create: 'search/term/new',
        remove: 'search/term/delete',
        probe: 'query_text',
        fill: async (page, stamp) => {
            await type(page, { query_text: `pw ${stamp}` });
            await field(page, 'store_id').selectOption({ index: 1 });
        },
    },
    {
        name: 'search synonym group',
        create: 'search/synonyms/new',
        remove: 'search/synonyms/delete',
        probe: 'synonyms',
        fill: (page, stamp) => type(page, { synonyms: `pwa${stamp},pwb${stamp}` }),
    },
    {
        name: 'site map',
        create: 'admin/sitemap/new',
        remove: 'admin/sitemap/delete',
        probe: 'sitemap_filename',
        fill: (page, stamp) => type(page, { sitemap_filename: `pw-${stamp}.xml`, sitemap_path: '/' }),
    },
    {
        name: 'email template',
        create: 'admin/email_template/new',
        remove: 'admin/email_template/delete',
        probe: 'template_code',
        fill: (page, stamp) => type(page, {
            template_code: `Pw ${stamp}`,
            template_subject: 'Pw subject',
            template_text: '<p>Pw</p>',
        }),
    },
    {
        name: 'inventory stock',
        create: 'inventory/stock/new',
        remove: 'inventory/stock/delete',
        probe: 'name',
        fill: (page, stamp) => type(page, { name: `Pw ${stamp}` }),
    },
    {
        name: 'product attribute',
        create: 'catalog/product_attribute/new',
        remove: 'catalog/product_attribute/delete',
        probe: 'attribute_code',
        fill: (page, stamp) => type(page, { 'frontend_label[0]': `Pw ${stamp}`, attribute_code: `pw_${stamp}` }),
    },
];

test.describe('Form Delete buttons', () => {
    // Admin success messages live in the one session, so a second test would take them.
    test.describe.configure({ mode: 'serial' });

    let leftover: { route: string; key: string; id: string } | null = null;

    test.afterEach(async ({ page }) => {
        if (leftover) {
            const { route, key, id } = leftover;
            leftover = null;
            await postDelete(page, `${route}/${key}/${id}/`, { [key]: id });
        }
    });

    for (const entity of entities) {
        test(`Delete removes a ${entity.name}`, async ({ page }) => {
            const stamp = String(Date.now());

            await page.goto(adminUrl(entity.create), { waitUntil: 'domcontentloaded' });
            await entity.fill(page, stamp);
            const probe = field(page, entity.probe);
            const value = await probe.inputValue();

            await page.getByRole('button', { name: 'Save & Continue', exact: true }).click();
            await expect(page).toHaveURL(/\/edit\/(.*\/)?[a-z_]*id\/\d+/);
            const [, key, id] = page.url().match(/\/([a-z_]*id)\/(\d+)/)!;
            leftover = { route: entity.remove, key, id };
            await expect(probe).toHaveValue(value);
            const editUrl = page.url();

            await page.getByRole('button', { name: 'Delete', exact: true }).click();
            await page.getByRole('dialog').getByRole('button', { name: 'Delete', exact: true }).click();
            await expect.poll(async () => (await currentMessages(page)).join(' '), { intervals: [100] })
                .toMatch(/deleted|removed/i);

            await page.goto(editUrl, { waitUntil: 'domcontentloaded' });
            await expect(page.locator(`input[value="${value}"]`)).toHaveCount(0);
            await expect(page.getByText(value, { exact: true })).toHaveCount(0);
            leftover = null;
        });
    }
});
