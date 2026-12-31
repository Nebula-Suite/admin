import { test, expect, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * A control reached backwards can end up under the sticky bars: Chrome scrolls a textarea to its
 * caret and ignores `scroll-margin-top`. The test adds its own controls to a real form, without
 * ids so that no scroll margin applies to them.
 */
async function openForm(page: Page, width: number): Promise<void> {
    await page.setViewportSize({ width, height: 700 });
    await page.goto(adminUrl('cms/page/new'));
    const bar = page.locator('.nebula-form-actions-bar');
    await expect(bar).toBeVisible();
    await bar.evaluate((element) => {
        const list = document.createElement('div');
        for (let i = 0; i < 20; i++) {
            const field = document.createElement(i % 4 ? 'textarea' : 'button');
            field.dataset.probe = String(i);
            if (field instanceof HTMLTextAreaElement) field.rows = 3;
            else field.textContent = 'Probe';
            field.style.display = 'block';
            field.style.width = '100%';
            list.append(field);
        }
        element.parentElement!.append(list);
    });
}

const probe = (page: Page, i: number) => page.locator(`[data-probe="${i}"]`);

/** How far the top of a control sits above the lower edge of the action bar. */
function hiddenPixels(page: Page, i: number): Promise<number> {
    return probe(page, i).evaluate((field) => {
        const bar = document.querySelector('.nebula-form-actions-bar')!.getBoundingClientRect();
        return bar.bottom - field.getBoundingClientRect().top;
    });
}

for (const width of [1440, 360]) {
    test(`Shift+Tab keeps every control below the sticky bars at ${width}px`, async ({ page }) => {
        await openForm(page, width);
        await probe(page, 19).focus();
        for (let i = 18; i >= 0; i--) {
            await page.keyboard.press('Shift+Tab');
            await expect(probe(page, i)).toBeFocused();
            await expect.poll(() => hiddenPixels(page, i)).toBeLessThanOrEqual(1);
        }
    });
}

test('a click on a partly covered textarea does not scroll the page', async ({ page }) => {
    await openForm(page, 1440);
    const field = probe(page, 5);
    await field.evaluate((element) => {
        const bar = document.querySelector('.nebula-form-actions-bar')!.getBoundingClientRect();
        window.scrollBy(0, element.getBoundingClientRect().top - bar.bottom + 30);
    });
    const before = await page.evaluate(() => window.scrollY);
    const box = (await field.boundingBox())!;
    await page.mouse.click(box.x + 20, box.y + box.height - 10);
    await expect(field).toBeFocused();
    await page.keyboard.type('typed');
    expect(await page.evaluate(() => window.scrollY)).toBe(before);
});
