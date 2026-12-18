import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Below the sidebar breakpoint the sidebar is an off-canvas drawer. Closed, it sits off screen but
 * used to stay in the tab order and the accessibility tree, so a keyboard user tabbed through
 * every hidden menu item (Nebula-Suite/admin#65). It is `inert` while closed there, and only there:
 * on desktop the sidebar, collapsed or not, must stay fully reachable.
 */

const DRAWER = 'aside.nebula-sidebar';
const TOGGLE = '.nebula-header-sidebar-toggle';
const MOBILE = { width: 320, height: 700 };
const DESKTOP = { width: 1280, height: 800 };

/**
 * Tabs through the page and reports whether focus ever landed inside the sidebar.
 *
 * @param {Page} page
 * @returns {Promise<boolean>}
 */
async function tabReachesSidebar(page: Page): Promise<boolean> {
    await page.locator(TOGGLE).focus();
    for (let i = 0; i < 60; i++) {
        await page.keyboard.press('Tab');
        const inside = await page.evaluate(
            (sel) => document.querySelector(sel)?.contains(document.activeElement) ?? false,
            DRAWER,
        );
        if (inside) {
            return true;
        }
    }
    return false;
}

test.beforeEach(async ({ page }) => {
    await page.setViewportSize(MOBILE);
    await page.goto(adminUrl('admin/dashboard'), { waitUntil: 'domcontentloaded' });
    await page.waitForFunction(() => document.body.classList.contains('sidebar-collapsed'));
});

test('closed drawer is inert and skipped by Tab at 320px', async ({ page }) => {
    await expect(page.locator(DRAWER)).toHaveJSProperty('inert', true);
    expect(await tabReachesSidebar(page)).toBe(false);
});

test('open drawer is reachable, Escape closes it and returns focus to the toggle', async ({ page }) => {
    await page.locator(TOGGLE).click();
    await expect(page.locator(DRAWER)).toHaveJSProperty('inert', false);
    await expect(page.locator(TOGGLE)).toHaveAttribute('aria-expanded', 'true');

    await page.locator(`${DRAWER} a`).first().focus();
    expect(await page.evaluate((sel) => document.querySelector(sel)?.contains(document.activeElement), DRAWER)).toBe(true);

    await page.keyboard.press('Escape');
    await expect(page.locator(DRAWER)).toHaveJSProperty('inert', true);
    await expect(page.locator(TOGGLE)).toBeFocused();
    await expect(page.locator(TOGGLE)).toHaveAttribute('aria-expanded', 'false');
});

test('growing to desktop width makes the sidebar reachable again', async ({ page }) => {
    await page.setViewportSize(DESKTOP);
    await expect(page.locator(DRAWER)).toHaveJSProperty('inert', false);
    await page.locator(`${DRAWER} a`).first().focus();
    expect(await page.evaluate((sel) => document.querySelector(sel)?.contains(document.activeElement), DRAWER)).toBe(true);
});
