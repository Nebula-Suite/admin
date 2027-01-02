import { test, expect, type Page } from '@playwright/test';
import { adminUrl, env } from '../support/env';
import { readAdminSession, writeAdminSession } from '../support/admin-secret-key';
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
    /** Set where saving returns to the grid: the record is then opened from its row. */
    savesToGrid?: boolean;
    /** The form's route, where the row's Edit link leads to another screen. */
    formRoute?: string;
    /** The button that saves, where the form has no Save & Continue. */
    save?: string;
    /** The list that shows the new record, where saving returns to another page of it. */
    list?: string;
    /** The parameter the delete route reads, where it is not the one in the edit address. */
    removeKey?: string;
    /** Set where the delete asks for the admin's own password. */
    confirmsPassword?: boolean;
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

/**
 * Chooses all store views where the form asks. A shop with one store view does not ask.
 *
 * @param {Page} page The admin page, on the new form.
 * @returns {Promise<void>}
 */
async function pickStoreViews(page: Page): Promise<void> {
    const all = page.locator('[data-scope-all]');
    if (await all.count()) {
        await all.check();
    }
}

/**
 * Records the session's form key again. Saving a role changes it, and every keyed URL built later
 * in the run would otherwise land on the Dashboard.
 *
 * @param {Page} page An admin page rendered after the change.
 * @returns {Promise<void>}
 */
async function recordFormKey(page: Page): Promise<void> {
    const formKey = await page.evaluate(() => (window as unknown as { FORM_KEY?: string }).FORM_KEY);
    const session = readAdminSession();
    if (session && formKey) {
        writeAdminSession({ ...session, formKey });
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
        fill: async (page, stamp) => {
            await type(page, { code: `Pw ${stamp}` });
            await page.getByRole('combobox', { name: 'Tax Class' }).selectOption({ label: 'Retail Customer' });
        },
    },
    {
        name: 'search term',
        create: 'search/term/new',
        remove: 'search/term/delete',
        probe: 'query_text',
        savesToGrid: true,
        fill: async (page, stamp) => {
            await type(page, { query_text: `pw ${stamp}` });
            await field(page, 'store_id').selectOption({ label: 'Default Store View' });
        },
    },
    {
        name: 'search synonym group',
        create: 'search/synonyms/new',
        remove: 'search/synonyms/delete',
        probe: 'synonyms',
        fill: async (page, stamp) => {
            await type(page, { synonyms: `pwa${stamp},pwb${stamp}` });
            await page.getByRole('combobox', { name: 'Scope' }).selectOption({ label: 'All Store Views' });
        },
    },
    {
        name: 'site map',
        create: 'admin/sitemap/new',
        remove: 'admin/sitemap/delete',
        probe: 'sitemap_filename',
        fill: async (page, stamp) => {
            await type(page, { sitemap_filename: `pw_${stamp}.xml`, sitemap_path: '/' });
            await page.getByRole('combobox', { name: 'Store View' }).selectOption({ label: 'Default Store View' });
        },
    },
    {
        name: 'email template',
        create: 'admin/email_template/new',
        remove: 'admin/email_template/delete',
        probe: 'template_code',
        savesToGrid: true,
        formRoute: 'admin/email_template/edit/id',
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
        fill: async (page, stamp) => {
            await type(page, { 'frontend_label[0]': `Pw ${stamp}`, attribute_code: `pw_${stamp}` });
            await page.getByRole('combobox', { name: 'Catalog Input Type' }).selectOption({ label: 'Text Field' });
        },
    },
    {
        name: 'checkout agreement',
        create: 'checkout/agreement/new',
        remove: 'checkout/agreement/delete',
        probe: 'name',
        savesToGrid: true,
        fill: async (page, stamp) => {
            await type(page, { name: `Pw ${stamp}`, checkbox_text: 'Pw' });
            await page.locator('.ql-editor').fill('Pw');
        },
    },
    {
        name: 'tax rule',
        savesToGrid: true,
        create: 'tax/rule/new',
        remove: 'tax/rule/delete',
        probe: 'code',
        fill: async (page, stamp) => {
            await type(page, { code: `Pw ${stamp}`, priority: '0', position: '0' });
            for (const option of ['US-CA-*-Rate 1', 'Retail Customer', 'Taxable Goods']) {
                await page.getByRole('checkbox', { name: option, exact: true }).check();
            }
        },
    },
    {
        name: 'tax rate',
        create: 'tax/rate/add',
        remove: 'tax/rate/delete',
        probe: 'code',
        save: 'Save Rate',
        savesToGrid: true,
        fill: (page, stamp) => type(page, { code: `Pw ${stamp}`, tax_postcode: '*', rate: '1' }),
    },
    {
        name: 'rating',
        create: 'nebula/rating/new',
        remove: 'review/rating/delete',
        probe: 'rating_code',
        save: 'Save Rating',
        savesToGrid: true,
        fill: (page, stamp) => type(page, { rating_code: `Pw ${stamp}` }),
    },
    {
        name: 'newsletter template',
        savesToGrid: true,
        create: 'newsletter/template/new',
        remove: 'newsletter/template/delete',
        probe: 'code',
        fill: async (page, stamp) => {
            await type(page, {
                code: `Pw ${stamp}`,
                subject: 'Pw subject',
                sender_name: 'Pw',
                sender_email: 'pw@example.com',
            });
            await page.locator('.ql-editor').fill('Pw');
        },
    },
    {
        name: 'catalog price rule',
        create: 'catalog_rule/promo_catalog/new',
        remove: 'catalog_rule/promo_catalog/delete',
        probe: 'name',
        fill: async (page, stamp) => {
            await type(page, { name: `Pw ${stamp}`, discount_amount: '1' });
            await field(page, 'simple_action').selectOption({ index: 1 });
            await page.getByRole('checkbox', { name: 'Main Website', exact: true }).check();
            await page.getByRole('checkbox', { name: 'Retailer', exact: true }).check();
        },
    },
    {
        name: 'customer',
        create: 'customer/index/new',
        remove: 'customer/index/delete',
        probe: 'nebula-eav-email',
        fill: async (page, stamp) => {
            await field(page, 'nebula-eav-firstname').fill('Pw');
            await field(page, 'nebula-eav-lastname').fill('Delete');
            await field(page, 'nebula-eav-email').fill(`pw-${stamp}@example.com`);
            await page.locator('summary', { hasText: 'Account Settings' }).click();
            await field(page, 'nebula-eav-website_id').selectOption({ label: 'Main Website' });
            await field(page, 'nebula-eav-group_id').selectOption({ label: 'General' });
        },
    },
    {
        name: 'admin role',
        savesToGrid: true,
        create: 'admin/user_role/editrole',
        remove: 'admin/user_role/delete',
        probe: 'rolename',
        fill: (page, stamp) => type(page, { rolename: `Pw ${stamp}`, current_password: env.adminPassword }),
    },
    {
        name: 'admin user',
        savesToGrid: true,
        create: 'admin/user/new',
        remove: 'admin/user/delete',
        probe: 'username',
        confirmsPassword: true,
        fill: async (page, stamp) => {
            await type(page, {
                username: `pw${stamp}`,
                firstname: 'Pw',
                lastname: 'Delete',
                email: `pw-${stamp}@example.com`,
                password: `Pw-${stamp}-secret`,
                password_confirmation: `Pw-${stamp}-secret`,
                current_password: env.adminPassword,
            });
            await field(page, 'user_role').selectOption({ label: 'Administrators' });
        },
    },
    {
        name: 'landing page',
        create: 'nebula_landing/page/new',
        remove: 'nebula_landing/page/delete',
        probe: 'title',
        fill: async (page, stamp) => {
            // The new page opens with its guide drawer over the form.
            const guide = page.getByRole('dialog', { name: 'How to build this page' });
            await expect(guide).toBeVisible();
            await page.keyboard.press('Escape');
            await expect(guide).toBeHidden();
            await type(page, { title: `Pw ${stamp}`, url_key: `pw-${stamp}` });
        },
    },
    {
        name: 'product label',
        create: 'nebula_product/label/new',
        remove: 'nebula_product/label/delete',
        probe: 'name',
        fill: async (page, stamp) => {
            await type(page, { name: `Pw ${stamp}`, text: 'Pw' });
            await field(page, 'type').selectOption({ index: 1 });
        },
    },
    {
        name: 'URL rewrite',
        create: 'admin/url_rewrite/edit',
        remove: 'admin/url_rewrite/delete',
        probe: 'request_path',
        save: 'Save',
        savesToGrid: true,
        list: 'admin/url_rewrite/index/sort/url_rewrite_id/dir/desc',
        fill: async (page, stamp) => {
            await type(page, { request_path: `pw-${stamp}.html`, target_path: 'contact' });
            await field(page, 'store_id').selectOption({ label: 'Default Store View' });
        },
    },
    {
        name: 'website',
        create: 'admin/system_store/newWebsite',
        remove: 'admin/system_store/deleteWebsitePost',
        removeKey: 'item_id',
        probe: 'website[name]',
        save: 'Save',
        savesToGrid: true,
        fill: (page, stamp) => type(page, { 'website[name]': `Pw ${stamp}`, 'website[code]': `pw_${stamp}` }),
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
            await postDelete(page, `${route}/${key}/${id}/`, { [key]: id, current_password: env.adminPassword });
        }
        await recordFormKey(page);
    });

    test('Save stores a search synonym group and returns to the list', async ({ page }) => {
        const entity = entities.find(({ name }) => name === 'search synonym group')!;
        await page.goto(adminUrl(entity.create), { waitUntil: 'domcontentloaded' });
        await entity.fill(page, String(Date.now()));
        const value = await field(page, entity.probe).inputValue();

        await page.getByRole('button', { name: 'Save', exact: true }).first().click();
        await page.waitForURL(/search\/synonyms\/(index\/|key\/|$)/, { waitUntil: 'domcontentloaded' });
        const href = (await page.locator('tr', { hasText: value }).getByRole('link', { name: 'Edit' })
            .or(page.getByRole('link', { name: value, exact: true })).first().getAttribute('href'))!;
        const [, key, id] = href.match(/\/([a-z_]*id)\/(\d+)/)!;
        leftover = { route: entity.remove, key, id };
        await page.goto(href, { waitUntil: 'domcontentloaded' });
        await expect(field(page, entity.probe)).toHaveValue(value);
    });

    for (const entity of entities) {
        test(`Delete removes a ${entity.name}`, async ({ page }) => {
            const stamp = String(Date.now());

            await page.goto(adminUrl(entity.create), { waitUntil: 'domcontentloaded' });
            await entity.fill(page, stamp);
            await pickStoreViews(page);
            const probe = field(page, entity.probe);
            const value = await probe.inputValue();

            await page.getByRole('button', { name: entity.save ?? 'Save & Continue', exact: true }).first().click();
            if (entity.savesToGrid) {
                if (entity.list) {
                    await page.waitForURL((url) => !url.pathname.includes('/edit'), { waitUntil: 'domcontentloaded' });
                    await page.goto(adminUrl(entity.list), { waitUntil: 'domcontentloaded' });
                }
                const href = (await page.locator('tr', { hasText: value }).getByRole('link', { name: 'Edit' })
                    .or(page.getByRole('link', { name: value, exact: true })).first().getAttribute('href'))!;
                const url = entity.formRoute ? adminUrl(`${entity.formRoute}/${href.match(/\/(\d+)\//)![1]}/`) : href;
                await page.goto(url, { waitUntil: 'domcontentloaded' });
            }
            await expect(page).toHaveURL(/\/edit(role|Website)?\/(.*\/)?([a-z_]*id|rate|rule)\/\d+/);
            const [, key, id] = page.url().match(/\/([a-z_]*id|rate|rule)\/(\d+)/)!;
            leftover = { route: entity.remove, key: entity.removeKey ?? key, id };
            await expect(probe).toHaveValue(value);
            const editUrl = page.url();
            if (entity.confirmsPassword) {
                await type(page, { current_password: env.adminPassword });
            }

            await page.getByRole('button', { name: /^Delete( [A-Z][a-z]+)*$/ }).click();
            await page.getByRole('dialog').getByRole('button', { name: /^(OK|Delete( [a-z]+)*)$/i }).click();
            await expect.poll(async () => (await currentMessages(page)).join(' '), { intervals: [100] })
                .toMatch(/deleted|removed/i);

            await page.goto(editUrl, { waitUntil: 'domcontentloaded' });
            await expect(page.locator(`input[value="${value}"]`)).toHaveCount(0);
            await expect(page.getByText(value, { exact: true })).toHaveCount(0);
            leftover = null;
        });
    }
});
