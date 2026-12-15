import { test, expect } from '@playwright/test';
import { adminUrl, env } from '../support/env';
import { NebulaGridPage } from '../pages/NebulaGridPage';

/**
 * Admin data-synchronization flow, end to end against a real Nebula admin:
 * load a NebulaGrid, narrow it with a filter, open a row's edit form, change a
 * field, Save, then reload from the server and assert the edit persisted — i.e.
 * the change was written through to the DB, not just held in the browser.
 *
 * Targets the stock CMS Pages grid/form (present on every install; overridable
 * via NEBULA_GRID_ROUTE). The filtered row is the one fixtures/seed.php creates
 * ("Nebula Playwright Page"), so run that seed first:
 *     php tests/playwright/fixtures/seed.php
 *
 * DESTRUCTIVE: the first test WRITES to the DB (saves a CMS page). Point it at a
 * disposable/staging instance, never production. It only ever edits the seeded
 * "content_heading" field of the seeded page and leaves the grid-visible title
 * untouched, so it is self-contained and idempotent across re-runs.
 */
test.describe('Nebula admin data synchronization', () => {
  // Matches ONLY the CMS page fixtures/seed.php creates ("Nebula Playwright
  // Page") — mirrors saved-views.spec.ts's UNIQUE_FILTER.
  const SEEDED_TITLE_FILTER = 'Playwright';

  // The field the flow mutates. "Content Heading" (content_heading) is a plain,
  // non-required, non-key CMS-page text field — safe to overwrite without
  // touching the URL key/identifier or the grid-visible title.
  const EDIT_FIELD_LABEL = 'Content Heading';

  test('edit a record, Save, reload → the change is persisted to the DB', async ({ page }) => {
    const grid = new NebulaGridPage(page);

    // 1. Load the grid and narrow it to the seeded row via the title filter.
    await grid.goto(env.gridRoute);
    await grid.expectLoaded();

    await grid.applyTextFilter('title', SEEDED_TITLE_FILTER);
    // Requires fixtures/seed.php to have run — otherwise there is nothing to edit.
    expect(
      await grid.rowCount(),
      `No CMS page matching "${SEEDED_TITLE_FILTER}" — run fixtures/seed.php first`,
    ).toBeGreaterThan(0);

    // 2. Open the matching row's edit form (actions column renders an "Edit"
    //    link -> cms/page/edit/page_id/{{page_id}}; full-page navigation).
    await grid.rows.first().getByRole('link', { name: 'Edit' }).click();

    // The Nebula form shell + its <form> element are present.
    // Addressed as the Nebula form, not `locator('form').first()`. The theme-switcher package
    // renders its own hidden `<form>` into the sidebar on every admin page, and it comes first in
    // the DOM, so the unscoped locator asserted on a form that has nothing to do with this page
    // and is never visible.
    await expect(page.locator('[x-data^="nebulaForm"]').first()).toBeVisible();
    await expect(page.locator('form[x-ref="nebulaForm"]')).toBeVisible();

    // 3. Change a field to a value unique to this run, so the reload assertion
    //    can only pass if THIS write reached the DB.
    //
    // The CMS page form is TABBED when nebula/cms_page_form/tabbed is on (the
    // UseTabbedCmsPageEditForm plugin swaps cms_page_edit for
    // cms_page_edit_tabs), and Content Heading then lives on the Content tab.
    // This spec predates that toggle and failed on 2026-08-14 with the field
    // resolved but hidden — the tab was simply not the active one.
    //
    // Conditional rather than unconditional, because the toggle is a merchant
    // setting: the spec has to pass with the flat form too, and clicking a tab
    // that is not there would swap one failure for another.
    const contentTab = page.getByRole('navigation', { name: 'Section Tabs' })
      .getByRole('button', { name: 'Content', exact: true });
    if (await contentTab.count() > 0) {
      await contentTab.first().click();
    }

    const token = `nebula-sync-${Date.now()}`;
    const field = page.getByLabel(EDIT_FIELD_LABEL, { exact: true });
    await expect(field).toBeVisible();
    await field.fill(token);

    // 4. Save & Continue -> validates, submits, and (back=continue) redirects
    //    back to this same edit page. Full-page navigation, so the form we see
    //    afterwards is a fresh server render, not the in-memory Alpine state.
    await page.getByRole('button', { name: 'Save & Continue' }).click();
    await expect(page.locator('[x-data^="nebulaForm"]').first()).toBeVisible();

    // 5. Reload once more (independent GET) and assert the field still holds the
    //    token — the edit synced through to the DB.
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page.getByLabel(EDIT_FIELD_LABEL, { exact: true })).toHaveValue(token);
  });

  /**
   * Exercises Nebula's explicit "Synchronize" feature — the media-storage
   * synchronize control (Nebula\Core\Block\Config\Form\Field\MediaSynchronize,
   * bound to the `nebulaMediaSync` Alpine component) that replaces Magento's
   * Prototype/RequireJS renderer under the Nebula admin.
   *
   * READ-ONLY on purpose. The Synchronize button is disabled until the
   * storage/database selects diverge from their saved baseline (`canSync`), and
   * clicking it POSTs to the sync endpoint, which triggers a real filesystem<->DB
   * media migration. We only assert the control is wired up and rendered; we
   * deliberately do NOT click it.
   */
  test('media-storage Synchronize control is wired up (read-only)', async ({ page }) => {
    // Advanced -> System config section hosts the "Storage Configuration for
    // Media" group. (Deep-link needs admin secret keys disabled — see README.)
    // `admin/system_config/...`, with the route's own front name. `adminUrl()` prepends the admin
    // base only, so the path this used to use resolved to a 404 and every assertion below it was
    // measuring an error page.
    await page.goto(adminUrl('admin/system_config/edit/section/system'), { waitUntil: 'domcontentloaded' });

    const syncWidget = page.locator('.nebula-media-sync');
    await expect(syncWidget).toHaveCount(1);

    // The Nebula button renders (Alpine x-text fills in "Synchronize"). textContent
    // is asserted rather than visibility, since the config group ships collapsed.
    await expect(syncWidget).toContainText(/Synchronize/i);
    await expect(syncWidget.locator('button').first()).toBeAttached();
  });
});
