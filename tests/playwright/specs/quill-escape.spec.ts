import { expect, test, type Locator, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Nebula-Suite/admin#62: Escape in any input on a product form moved focus into `.ql-editor`.
 *
 * The link and table dialogs listen for Escape on the window even while closed, and their close
 * handlers refocused the editor unconditionally. The editor now takes focus back only when one of
 * its own dialogs was actually open.
 */

const FORM_ROUTE = process.env.NEBULA_QUILL_FORM_ROUTE || 'catalog/product/new/set/4/type/simple/';
const HOST = '[x-data*="nebulaField_quill"]';

/**
 * Opens the product form with its short description editor ready.
 *
 * @param {Page} page
 * @returns {Promise<Locator>} The Quill host element.
 */
async function openEditor(page: Page): Promise<Locator> {
    await page.goto(adminUrl(FORM_ROUTE));

    const help = page.getByRole('dialog', { name: /How to build this page/i });
    if (await help.isVisible().catch(() => false)) {
        await help.getByRole('button', { name: 'Close' }).click();
        await expect(help).toBeHidden();
    }

    const contentTab = page.getByRole('navigation', { name: 'Section Tabs' })
        .getByRole('button', { name: 'Content', exact: true });
    if (await contentTab.isVisible().catch(() => false)) {
        await contentTab.click();
    }

    const host = page.locator(HOST).first();
    await expect(host, 'no Quill field on this form').toBeAttached({ timeout: 20_000 });

    const panel = host.locator('xpath=ancestor::details[1]');
    if (!await panel.evaluate((el) => (el as HTMLDetailsElement).open)) {
        await panel.locator('summary').first().click();
    }
    await expect(host.locator('.ql-editor')).toBeVisible({ timeout: 20_000 });
    await expect.poll(
        () => host.evaluate((el) => (window as never as { Alpine: { $data: (e: Element) => Record<string, unknown> } })
            .Alpine.$data(el).editorReady),
        { timeout: 20_000 },
    ).toBe(true);

    return host;
}

/**
 * @param {Locator} host
 * @returns {Promise<boolean>} Whether focus is inside this editor's `.ql-editor`.
 */
function focusInEditor(host: Locator): Promise<boolean> {
    return host.evaluate((el) => el.querySelector('.ql-editor')?.contains(document.activeElement) ?? false);
}

test.describe('Quill Escape handling', () => {
    test('Escape in a plain input keeps focus there', async ({ page }) => {
        const host = await openEditor(page);
        // A bare input outside the editor: the window-level listeners fire for Escape anywhere.
        const input = page.locator('#quill-escape-probe');
        await page.evaluate(() => {
            const probe = document.createElement('input');
            probe.id = 'quill-escape-probe';
            probe.type = 'text';
            document.body.prepend(probe);
        });
        await input.focus();
        await expect(input).toBeFocused();

        await page.keyboard.press('Escape');

        await expect(input).toBeFocused();
        expect(await focusInEditor(host)).toBe(false);
    });

    test('Escape in the link dialog closes it and returns focus to the editor', async ({ page }) => {
        const host = await openEditor(page);
        await host.locator('.ql-editor').click();
        await host.evaluate((el) => (window as never as {
            Alpine: { $data: (e: Element) => { openLinkDialog: () => void } };
        }).Alpine.$data(el).openLinkDialog());

        const urlInput = host.locator('[x-ref="linkUrlInput"]');
        await expect(urlInput).toBeFocused();

        await page.keyboard.press('Escape');

        await expect(urlInput).toBeHidden();
        await expect.poll(() => focusInEditor(host)).toBe(true);
    });
});
