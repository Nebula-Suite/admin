import { test, expect } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * The form action bar wraps its buttons when they do not fit on one line. Translated labels and
 * buttons from other modules make it wider than any one locale shows, so the test adds its own.
 */
for (const width of [1440, 1280, 640, 360]) {
  test(`a crowded action bar stays inside the page at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 800 });
    await page.goto(adminUrl('cms/page/new'));

    const actions = page.locator('.nebula-form-actions-right');
    const save = actions.locator('button.nebula-btn--primary[data-nebula-save-action]');
    await expect(save).toBeVisible();
    await actions.evaluate((group) => {
      const source = group.querySelector('button.nebula-btn--primary[data-nebula-save-action]')!;
      for (let i = 0; i < 6; i++) {
        const copy = document.createElement('button');
        copy.type = 'button';
        copy.className = source.className;
        copy.textContent = 'Opslaan en verder bewerken';
        group.insertBefore(copy, source);
      }
    });

    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(overflow).toBe(0);
    await save.scrollIntoViewIfNeeded();
    await expect(save).toBeInViewport({ ratio: 1 });
  });
}
