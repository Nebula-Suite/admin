import { expect, test } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * NA#221: the keystroke that vanished after a source -> visual round trip.
 *
 * Typing commits through Quill's `text-change` handler, which acts only on `source === 'user'`.
 * After the swap that rebuilds the editor's contents, the first real keystroke was dropped by
 * Quill's own mutation filter, so the DOM showed the character and the model never saw it: the
 * field looked edited and saved the old value.
 *
 * The assertion pair is deliberate. The DOM check proves the keystroke reached the editor, so a
 * focus or typing failure cannot masquerade as the ghost. The model check is the defect itself.
 */

// A new simple product. `short_description` is the cheapest Quill host on the estate: Pro's CMS
// renderer claims only `description` among catalog attributes and hands everything else to Quill
// (NebulaCmsWysiwygRenderer::CATALOG_NEBULA_ATTRIBUTES), and a brand-new product's field is empty,
// so it is not lossy and opens in the visual view. No fixture, and no existing record is touched.
const FORM_ROUTE = process.env.NEBULA_QUILL_FORM_ROUTE || 'catalog/product/new/set/4/type/simple/';

const HOST = '[x-data*="nebulaField_quill"]';

test.describe('Quill source/visual round trip', () => {
    test.beforeEach(async ({ page }) => {
        // A remembered view opens the field in HTML and would skip the swap under test.
        await page.addInitScript(() => {
            Object.keys(window.localStorage)
                .filter((key) => key.startsWith('nebula.quill.view.'))
                .forEach((key) => window.localStorage.removeItem(key));
        });
    });

    test('a keystroke after returning from HTML view reaches the model', async ({ page }) => {
        await page.goto(adminUrl(FORM_ROUTE));

        // The form opens with its how-to dialog over the tabs, and the wysiwyg lives on a tab that
        // is not in the DOM until it is selected.
        const help = page.getByRole('dialog', { name: /How to build this page/i });
        if (await help.isVisible().catch(() => false)) {
            await help.getByRole('button', { name: 'Close' }).click();
            await expect(help).toBeHidden();
        }

        // Some screens render this form tabbed and some unified, so the tab is optional.
        const contentTab = page.getByRole('navigation', { name: 'Section Tabs' })
            .getByRole('button', { name: 'Content', exact: true });
        if (await contentTab.isVisible().catch(() => false)) {
            await contentTab.click();
        }

        const host = page.locator(HOST).first();
        await expect(host, 'no Quill field on this form').toBeAttached({ timeout: 20_000 });

        // Nebula renders each form section as a <details> panel, and the one holding
        // short_description is collapsed on arrival. Open it the way an admin would.
        const panel = host.locator('xpath=ancestor::details[1]');
        if (!await panel.evaluate((el) => (el as HTMLDetailsElement).open)) {
            await panel.locator('summary').first().click();
        }

        const editor = host.locator('.ql-editor');
        await expect(editor).toBeVisible({ timeout: 20_000 });

        const state = (key: string) => host.evaluate(
            (el, k) => (window as never as { Alpine: { $data: (e: Element) => Record<string, unknown> } })
                .Alpine.$data(el)[k],
            key,
        );
        const model = async () => String(await state('value') ?? '');

        await expect.poll(() => state('editorReady'), { timeout: 20_000 }).toBe(true);

        // Baseline. If typing does not commit BEFORE any swap, the rest of this test says nothing
        // about the swap.
        await editor.click();
        await page.keyboard.type('ALPHA-before-swap');
        await expect.poll(model, { timeout: 10_000 }).toContain('ALPHA-before-swap');

        const toggle = host.locator('.nebula-quill-toggle');
        await expect(toggle).toBeVisible();

        await toggle.click();
        await expect.poll(() => state('sourceMode'), { timeout: 10_000 }).toBe(true);

        // The swap under test. Until #313 this direction was not offered at all: the toggle
        // latched on the way in and the template hid the control on the same flag.
        await expect(toggle, 'the way back to the visual editor is not offered').toBeVisible();
        await toggle.click();
        await expect.poll(() => state('sourceMode'), { timeout: 10_000 }).toBe(false);
        await expect(editor).toBeVisible();

        await editor.click();
        await page.keyboard.type('BETA-after-swap');

        // The keystroke reached the editor.
        await expect
            .poll(() => editor.innerText(), { timeout: 10_000 })
            .toContain('BETA-after-swap');

        // And the model has it. This is the half #221 broke.
        await expect
            .poll(model, { timeout: 10_000 })
            .toContain('BETA-after-swap');
    });
});

/**
 * The same swap, on the email editor's Visual tab.
 *
 * Re-entering Visual calls `visualController.setHtml(...)` (`pages/email-editor.ts`), which is a
 * full content replace on a live editor — the #221 sequence exactly. It reached the seam only
 * after review: the original #313 converted `createStandaloneQuill.setHtml`, which has no in-repo
 * callers, while this path kept `setContents([]) + dangerouslyPasteHTML`.
 *
 * Executed against the served Magento admin during 1.0.0 integration on 2026-09-20.
 * The field test exposed the remaining Alpine proxy regression; both pass after unwrapping
 * the field editor instance before invoking Quill.
 */
test.describe('Email Visual tab re-entry', () => {
    test('a keystroke after re-entering the Visual tab reaches the source', async ({ page }) => {
        await page.goto(adminUrl(process.env.NEBULA_EMAIL_EDITOR_ROUTE || 'nebulaemail/editor/index/'));

        const root = page.locator('[data-testid="nebula-email-editor"]');
        await expect(root, 'the email editor did not mount').toBeAttached({ timeout: 20_000 });

        const visualTab = page.locator('[data-testid="email-tab-visual"]');
        const codeTab = page.locator('[data-testid="email-tab-code"]');
        const visualHost = page.locator('[data-testid="email-visual-host"]');

        const source = () => root.evaluate(
            (el) => String(
                (window as never as { Alpine: { $data: (e: Element) => { core?: { getSource?: () => string } } } })
                    .Alpine.$data(el).core?.getSource?.() ?? '',
            ),
        );

        // First entry builds the editor.
        await visualTab.click();
        const body = visualHost.locator('.ql-editor');
        await expect(body).toBeVisible({ timeout: 20_000 });

        // Baseline, as in the field test: if typing does not commit before the re-entry, the rest
        // proves nothing about the re-entry.
        await body.click();
        await page.keyboard.type('ALPHA-before-reentry');
        await expect.poll(source, { timeout: 10_000 }).toContain('ALPHA-before-reentry');

        // Leave and come back. This is the swap: setHtml on an editor that already has content.
        await codeTab.click();
        await visualTab.click();
        await expect(body).toBeVisible({ timeout: 20_000 });

        await body.click();
        await page.keyboard.type('BETA-after-reentry');

        // The keystroke reached the editor...
        await expect.poll(() => body.innerText(), { timeout: 10_000 }).toContain('BETA-after-reentry');

        // ...and the serialized source followed it. This is the half the ghost broke.
        await expect.poll(source, { timeout: 10_000 }).toContain('BETA-after-reentry');
    });
});
