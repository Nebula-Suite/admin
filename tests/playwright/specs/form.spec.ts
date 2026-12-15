import { test, expect } from '@playwright/test';
import { adminUrl, env } from '../support/env';

/**
 * Functional form test against a Nebula-rendered admin form (default: new CMS
 * Page). Override NEBULA_FORM_NEW_ROUTE in .env.playwright for a different form.
 *
 * The Nebula form renders `<form x-ref="nebulaForm">` inside an
 * `x-data="nebulaForm(...)"` shell with a sticky action bar (Save buttons).
 */
test.describe('Nebula form', () => {
  test('renders the Nebula form shell with a Save action', async ({ page }) => {
    await page.goto(adminUrl(env.formNewRoute), { waitUntil: 'domcontentloaded' });

    // The Nebula form shell + the actual <form> element are present.
    // Addressed as the Nebula form, not `locator('form').first()`. The theme-switcher package
    // renders its own hidden `<form>` into the sidebar on every admin page, and it comes first in
    // the DOM, so the unscoped locator asserted on a form that has nothing to do with this page
    // and is never visible.
    await expect(page.locator('[x-data^="nebulaForm"]').first()).toBeVisible();
    await expect(page.locator('form[x-ref="nebulaForm"]')).toBeVisible();

    // A Save control is rendered in the action bar.
    await expect(page.getByRole('button', { name: /save/i }).first()).toBeVisible();
  });

  test('renders form fields for the entity', async ({ page }) => {
    await page.goto(adminUrl(env.formNewRoute), { waitUntil: 'domcontentloaded' });

    // At least one editable field is present (text/select/textarea/toggle).
    // Scoped to the Nebula form for the reason above: an unscoped `form input` also counts the
    // theme switcher's, so this could pass on a page whose own form rendered nothing.
    const fields = page.locator(
      'form[x-ref="nebulaForm"] input, form[x-ref="nebulaForm"] select, form[x-ref="nebulaForm"] textarea',
    );
    expect(await fields.count()).toBeGreaterThan(0);
  });
});
