import { test, expect, Locator, Page } from '@playwright/test';
import { execFileSync } from 'child_process';
import * as path from 'path';
import { adminUrl } from '../support/env';

/**
 * Create a landing page in one go: new page, name, heading, URL key, content, one Save, and the
 * page renders on the storefront.
 *
 * The create flow was rebuilt so that a single Save publishes (the Enabled
 * toggle used to default to off) and the URL key is generated server side. Nothing checked the
 * whole path, so a regression in any one hop (default toggle, slug generation, store assignment,
 * the rewrite the Save writes) would only show as a 404 on the storefront.
 *
 * Every hop is a real click or keystroke, and the clicks are counted the way a merchant would
 * count them: the Add New button, each field focused, Save. The count is printed and attached to
 * the report because #297 asks for it as a number, not as a claim.
 *
 * The URL key field stays empty on purpose, so the spec also proves the server generates the key
 * from the heading. Pro steps (content editor on the unsaved page) run only where Pro is linked,
 * which the CI job signals with LP_PRO=1.
 */
const FIXTURE = path.resolve(__dirname, '../fixtures/landing-page-created.php');
const SUFFIX = Date.now().toString(36);
const TITLE = `Playwright create ${SUFFIX}`;
const HEADING = `Create flow heading ${SUFFIX}`;
const BODY = `Body copy typed by the create spec ${SUFFIX}`;
const EXPECTED_URL_KEY = `create-flow-heading-${SUFFIX}`;

const PRO = process.env.LP_PRO === '1';

let clicks = 0;

/**
 * Clicks a locator and counts it.
 *
 * @param {Locator} target
 * @returns {Promise<void>}
 */
async function click(target: Locator): Promise<void> {
    clicks++;
    await target.click();
}

/**
 * Opens the landing page grid by following the menu link (a hand built admin URL carries no
 * session key and lands on the dashboard).
 *
 * @param {Page} page
 * @returns {Promise<void>}
 */
async function openGrid(page: Page): Promise<void> {
    await page.goto(adminUrl('nebula_landing/page/'), { waitUntil: 'domcontentloaded' });
    await expect(page.getByRole('link', { name: /new landing page/i }).first()).toBeVisible();
}

/**
 * Opens the Content tab when the shop uses the tabbed edit layout (nebula/theme/use_tabbed_edit_layouts,
 * on in CI). The classic layout shows the content field at once, so there is nothing to click.
 *
 * @param {Page} page
 * @returns {Promise<void>}
 */
async function openContentTab(page: Page): Promise<void> {
    const tab = page.locator('[data-nebula-tab-id="content_tab"]');
    if (await tab.count()) {
        await click(tab);
    }
}

/**
 * Pro replaces the content field with an "Edit content" button that opens the Nebula Content
 * editor in a dialog iframe. The editor works before the first save and hands its tree to the
 * form, so the body is added as a Text component and the page Save publishes it.
 *
 * @param {Page} page
 * @returns {Promise<void>}
 */
async function typeBodyInProEditor(page: Page): Promise<void> {
    await click(page.getByRole('button', { name: /edit content/i }));
    const editor = page.frameLocator('dialog iframe');

    await click(editor.getByRole('button', { name: 'Add a block' }).first());
    await click(editor.getByText('Text', { exact: true }).locator('visible=true').first());
    await click(editor.locator('button[title="Edit"]').locator('visible=true').last());

    const quill = editor.locator('.ql-editor');
    await click(quill);
    await page.keyboard.press('ControlOrMeta+A');
    await page.keyboard.type(BODY);

    await click(editor.getByRole('button', { name: 'Done' }).first());
    await expect(page.locator('dialog[open] iframe')).toHaveCount(0);
}

test.describe('create a landing page', () => {
    test.afterAll(() => {
        execFileSync('php', [FIXTURE, TITLE], { encoding: 'utf8' });
    });

    test('one Save publishes a page that renders on the storefront', async ({ page }) => {
        await openGrid(page);

        await click(page.getByRole('link', { name: /new landing page/i }).first());
        await expect(page.locator('#nebula-field-title')).toBeVisible();

        const guide = page.getByRole('dialog', { name: /how to build this page/i });
        if (await guide.isVisible()) {
            await click(guide.getByRole('button').first());
            await expect(guide).toBeHidden();
        }

        await click(page.locator('#nebula-field-title'));
        await page.locator('#nebula-field-title').fill(TITLE);

        await click(page.locator('#nebula-field-heading'));
        await page.locator('#nebula-field-heading').fill(HEADING);

        await expect(page.locator('#nebula-field-url_key')).toHaveValue('');

        const allViews = page.locator('[data-scope-all]');
        if (await allViews.count()) await allViews.check();

        await openContentTab(page);

        if (PRO) {
            await typeBodyInProEditor(page);
        } else {
            await click(page.locator('.ql-editor').first());
            await page.keyboard.type(BODY);
        }

        await click(page.locator('[data-nebula-save-action="saveWithBack"].nebula-btn--primary').first());
        await expect(page).toHaveURL(/nebula_landing\/page\/(?!new)/, { timeout: 30_000 });

        test.info().annotations.push({ type: 'clicks', description: String(clicks) });
        console.log(`CREATE_PAGE_CLICKS=${clicks}`);

        const response = await page.request.get(`/${EXPECTED_URL_KEY}`);
        expect(response.status(), `storefront /${EXPECTED_URL_KEY}`).toBe(200);
        const html = await response.text();
        expect(html).toContain(HEADING);
        expect(html).toContain(BODY);
    });
});
