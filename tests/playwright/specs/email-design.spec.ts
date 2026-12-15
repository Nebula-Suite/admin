import { test as base, expect } from '@playwright/test';
import { NebulaEmailDesignPage } from '../pages/NebulaEmailDesignPage';

/**
 * E2E for the Email Header & Footer design page (Marketing > Email Header & Footer).
 * Read-only behaviours — page load, composed styled preview, edit -> preview,
 * store switch. The destructive save/reset round-trip is covered by PartialManagerTest.
 */
const test = base.extend<{ design: NebulaEmailDesignPage }>({
    design: async ({ page }, use) => {
        await use(new NebulaEmailDesignPage(page));
    },
});

test.describe('Email Header & Footer design page', () => {
    test.beforeEach(async ({ design }) => {
        await design.goto();
        test.skip(
            !(await design.isInstalled()),
            'Email design page not installed yet — pending module build.',
        );
    });

    test('renders the store selector, header + footer editors and preview', async ({ design }) => {
        await design.expectLoaded();
        await expect(design.storeSelect).toBeVisible();
        await expect(design.headerEditor()).toBeVisible();
        await expect(design.footerEditor()).toBeVisible();
    });

    test('the preview composes a styled email from the header, a body and the footer', async ({
        design,
    }) => {
        // The representative body seeded by Block\Adminhtml\Design renders between
        // the real header and footer — so the preview is never blank and shows the
        // actual chrome.
        await expect(design.previewBody()).toContainText(/preview of how your transactional emails/i);
    });

    test('editing the header flows into the live preview', async ({ design }) => {
        const marker = `PW-HDR-${Date.now()}`;
        await design.appendToHeader(`<div>${marker}</div>`);
        // The edit dirties the page and re-renders the composed preview.
        await expect(design.dirtyIndicator).toBeVisible();
        await expect(design.previewBody()).toContainText(marker);
    });

    test('switching the store view reloads the page for that store', async ({ design, page }) => {
        const options = design.storeSelect.locator('option');
        test.skip((await options.count()) < 2, 'needs at least two store views');

        const secondValue = (await options.nth(1).getAttribute('value')) ?? '';
        await design.storeSelect.selectOption(secondValue);
        await page.waitForLoadState('domcontentloaded');
        await expect(page).toHaveURL(new RegExp(`store=${secondValue}`));
    });
});
