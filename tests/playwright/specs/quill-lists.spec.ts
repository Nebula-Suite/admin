import { execFileSync } from 'child_process';
import * as path from 'path';
import { expect, test, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Nebula-Suite/admin#178: the visual editor stored bulleted lists as `<ol data-list="bullet">`,
 * which renders as a numbered list outside the editor.
 */

const FIXTURE = path.resolve(__dirname, '../fixtures/list-product.php');
const HOST = '[x-data*="nebulaField_quill"]';
const LIST = '<p>Intro</p><ul><li>One<ul><li>Deep</li></ul></li><li>Two</li></ul><ol><li>First</li></ol>';

/**
 * Runs the fixture script.
 *
 * @param {string[]} args
 * @returns {string}
 */
function fixture(...args: string[]): string {
    return execFileSync('php', [FIXTURE, ...args], { encoding: 'utf8' }).trim();
}

/**
 * Opens the product and waits for its description editor.
 *
 * @param {Page} page
 * @param {string} id
 * @returns {Promise<import('@playwright/test').Locator>}
 */
async function openDescription(page: Page, id: string) {
    await page.goto(adminUrl(`catalog/product/edit/id/${id}/`));

    const help = page.getByRole('dialog', { name: /How to build this page/i });
    if (await help.isVisible().catch(() => false)) {
        await help.getByRole('button', { name: 'Close' }).click();
    }
    const contentTab = page.getByRole('navigation', { name: 'Section Tabs' })
        .getByRole('button', { name: 'Content', exact: true });
    if (await contentTab.isVisible().catch(() => false)) {
        await contentTab.click();
    }

    const host = page.locator(`${HOST}:has([name="product[description]"])`)
        .or(page.locator(HOST).filter({ hasText: 'Intro' })).first();
    await expect(host).toBeAttached({ timeout: 20_000 });
    const panel = host.locator('xpath=ancestor::details[1]');
    if (await panel.count() && !await panel.evaluate((el) => (el as HTMLDetailsElement).open)) {
        await panel.locator('summary').first().click();
    }
    await expect(host.locator('.ql-toolbar, .ql-editor').first()).toBeAttached({ timeout: 20_000 });

    return host;
}

/**
 * Saves the product and waits for the success message.
 *
 * @param {Page} page
 * @returns {Promise<void>}
 */
async function save(page: Page): Promise<void> {
    await page.getByRole('button', { name: 'Save & Continue' }).first().click();
    await expect(page.getByText('You saved the product.').filter({ visible: true }).first()).toBeVisible({ timeout: 30_000 });
}

test.describe('Quill lists', () => {
    // One product, so the tests take turns.
    test.describe.configure({ mode: 'default' });

    test.afterAll(() => {
        fixture('delete');
    });

    test('saving an edited field keeps bulleted, nested and numbered lists', async ({ page }) => {
        const host = await openDescription(page, fixture('create', LIST));

        // With no remembered view, a field opens in HTML only when the editor cannot reproduce it.
        await expect(host.locator('.ql-editor')).toContainText('Intro');
        const editor = host.locator('.ql-editor');
        const openedInVisual = await editor.isVisible();
        expect.soft(openedInVisual, 'plain lists open in the visual editor').toBe(true);
        if (!openedInVisual) {
            await host.locator('.nebula-quill-toggle').click();
        }
        await host.locator('.ql-editor p').first().click();
        await page.keyboard.press('End');
        await page.keyboard.type(' typed');
        await save(page);

        expect(fixture('read')).toBe(LIST.replace('Intro', 'Intro typed'));
    });

    test('opening and saving repairs a list stored in the editor\'s own form', async ({ page }) => {
        const broken = '<p>Intro</p><ol><li data-list="bullet">One</li>'
            + '<li data-list="bullet" class="ql-indent-1">Deep</li></ol>';
        await openDescription(page, fixture('create', broken));
        await save(page);

        expect(fixture('read')).toBe('<p>Intro</p><ul><li>One<ul><li>Deep</li></ul></li></ul>');
    });

    test('repairing a list changes nothing else in the field', async ({ page }) => {
        const around = (list: string): string => '<p>Intro<br/></p>\n<table><tbody>{{depend sku}}'
            + `<tr><td>Cell</td></tr>{{/depend}}</tbody></table>\n${list}\n<p class='x'>After</p>`;
        await openDescription(page, fixture('create', around('<ol><li data-list="bullet">One</li></ol>')));
        await save(page);

        // A form submit sends every newline as CRLF.
        expect(fixture('read').replace(/\r\n/g, '\n')).toBe(around('<ul><li>One</li></ul>'));
    });

    const one = '<li data-list="bullet">One</li>';
    const two = '<li data-list="bullet" class="ql-indent-1">Two</li>';
    const between = [
        ['a directive', `<p>Intro</p><ol>${one}{{depend sku}}${two}{{/depend}}</ol>`],
        ['a comment', `<p>Intro</p><ol>${one}<!-- keep -->${two}</ol>`],
        ['a directive, nested', `<p>Intro</p><div><ol>${one}{{depend sku}}${two}{{/depend}}</ol></div>`],
        ['a comment, nested', `<p>Intro</p><div><ol>${one}<!-- keep -->${two}</ol></div>`],
    ];

    for (const [what, stored] of between) {
        test(`saving keeps ${what} between list items`, async ({ page }) => {
            const id = fixture('create', stored);
            const host = await openDescription(page, id);
            await save(page);

            expect(fixture('read'), 'after open and save').toBe(stored);

            await openDescription(page, id);
            const source = host.locator('textarea:visible');
            await source.fill((await source.inputValue()).replace('Intro', 'Intro typed'));
            await save(page);

            expect(fixture('read'), 'after an edit').toBe(stored.replace('Intro', 'Intro typed'));
        });
    }
});
