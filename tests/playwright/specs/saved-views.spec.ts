import { test, expect } from '@playwright/test';
import { env } from '../support/env';
import { NebulaGridPage } from '../pages/NebulaGridPage';

/**
 * Functional coverage for the Nebula grid saved-views feature (Nebula_Grid):
 * save/switch/set-default/rename/delete, the sticky-default escape hatch, and
 * filter preservation across pagination/sort. Against a real Nebula grid
 * (default: CMS Pages — override NEBULA_GRID_ROUTE in .env.playwright).
 *
 * Saved views are scoped per-admin-user (GridViewManager stamps/validates
 * admin_user_id on every read/write), so this suite only ever touches views
 * owned by the Playwright test admin — it cannot collide with other users.
 *
 * Grouped as a single `describe.serial`: the lifecycle and sticky-default
 * tests both drive the ONE default-view slot per (user, grid) —
 * GridViewManager::setDefault() unsets every other default when one is set —
 * so letting them run concurrently (this config runs `fullyParallel`) could
 * race and have one test's default flip the other's. Every test deletes the
 * view(s) it creates; `afterEach` also does a best-effort sweep so a failed
 * run doesn't poison the next one.
 */
test.describe.serial('Nebula grid saved views', () => {
  // Matches ONLY the CMS page fixtures/seed.php creates ("Nebula Playwright
  // Page") — a precise, single-row filtered set.
  const UNIQUE_FILTER = 'Playwright';
  // Matches a broad slice of the stock CMS sample-data titles — deliberately
  // NOT unique, so the filtered set itself spans multiple pages once pageSize
  // is small. A 1-row filter like UNIQUE_FILTER would render no "Next page"
  // link at all, so it can't exercise pagination.
  const BROAD_FILTER = 'e';

  const TEST_VIEW_NAMES = ['PW View A', 'PW View B', 'PW Sticky Default', 'PW Desc Sort'];

  test.afterEach(async ({ page }) => {
    const grid = new NebulaGridPage(page);
    await grid.goto(env.gridRoute);
    await grid.expectLoaded();
    for (const name of TEST_VIEW_NAMES) {
      await grid.deleteViewIfExists(name);
    }
  });

  test('view lifecycle: save, switch, set default, reload applies, rename, delete', async ({ page }) => {
    const grid = new NebulaGridPage(page);

    await grid.goto(env.gridRoute);
    await grid.expectLoaded();

    // Filter the grid, then save the current (filtered) state as a new view.
    await grid.applyTextFilter('title', UNIQUE_FILTER);
    const filteredTotal = await grid.totalCount();
    expect(filteredTotal).toBeGreaterThan(0);

    await grid.saveCurrentViewAs('PW View A');
    expect(await grid.listViewNames()).toContain('PW View A');

    // Move away from that state so switching back is an observable change.
    await grid.clearFilters();
    expect(await grid.getFilterValue('title')).toBe('');
    expect(await grid.totalCount()).toBeGreaterThan(filteredTotal);

    // Switch back -> the view's filter is re-applied (input AND rows).
    await grid.switchToView('PW View A');
    expect(await grid.getFilterValue('title')).toBe(UNIQUE_FILTER);
    expect(await grid.rowCount()).toBeGreaterThan(0);
    expect(await grid.totalCount()).toBe(filteredTotal);

    // Set it default, then load the grid fresh (NO query params at all) ->
    // the default view's filter seeds the render, not just the filter boxes.
    await grid.setViewDefault('PW View A');
    await grid.goto(env.gridRoute);
    await grid.expectLoaded();
    expect(await grid.getFilterValue('title')).toBe(UNIQUE_FILTER);
    expect(await grid.totalCount()).toBe(filteredTotal);

    // Rename -> the dropdown reflects the new name (and drops the old one).
    await grid.renameView('PW View A', 'PW View B');
    const namesAfterRename = await grid.listViewNames();
    expect(namesAfterRename).toContain('PW View B');
    expect(namesAfterRename).not.toContain('PW View A');

    // Delete -> gone from the dropdown.
    await grid.deleteView('PW View B');
    expect(await grid.listViewNames()).not.toContain('PW View B');
  });

  test('sticky-default escape hatch: Clear filters shows everything, not the default', async ({ page }) => {
    const grid = new NebulaGridPage(page);

    await grid.goto(env.gridRoute);
    await grid.expectLoaded();

    await grid.applyTextFilter('title', UNIQUE_FILTER);
    const filteredTotal = await grid.totalCount();
    expect(filteredTotal).toBeGreaterThan(0);

    await grid.saveCurrentViewAs('PW Sticky Default');
    await grid.setViewDefault('PW Sticky Default');

    // Fresh load, no query params -> the default's filter seeds the grid.
    await grid.goto(env.gridRoute);
    await grid.expectLoaded();
    expect(await grid.getFilterValue('title')).toBe(UNIQUE_FILTER);
    expect(await grid.totalCount()).toBe(filteredTotal);

    // The escape hatch under test: Clear filters must show EVERYTHING, not
    // re-seed the sticky default. This is the exact trap the fix closed off.
    await grid.clearFilters();
    expect(await grid.getFilterValue('title')).toBe('');
    expect(await grid.totalCount()).toBeGreaterThan(filteredTotal);

    await grid.deleteView('PW Sticky Default');
  });

  test('filter preservation across pagination and sort', async ({ page }) => {
    const grid = new NebulaGridPage(page);

    await grid.goto(env.gridRoute);
    await grid.expectLoaded();

    // A broad filter + a small pageSize so the FILTERED set itself spans
    // multiple pages — this is what actually exercises getGridUrl()'s
    // _query round-trip on pagination/sort links (the unit test could only
    // mock this; here it's the real navigation + real server render).
    await grid.applyTextFilter('title', BROAD_FILTER);
    await grid.setPageSize(10);
    expect(await grid.getFilterValue('title')).toBe(BROAD_FILTER);

    const { totalPages } = await grid.currentPage();
    expect(totalPages).toBeGreaterThan(1);
    const filteredTotal = await grid.totalCount();

    // Paginate -> filter still active: input still shows it, and the total
    // is still the SAME filtered count (not reset to the full unfiltered set).
    await grid.nextPage();
    expect(await grid.getFilterValue('title')).toBe(BROAD_FILTER);
    expect(await grid.rowCount()).toBeGreaterThan(0);
    expect(await grid.totalCount()).toBe(filteredTotal);
    expect((await grid.currentPage()).page).toBe(2);

    // Sort by a header from there -> filter still active.
    await grid.sortBy('Title');
    expect(await grid.getFilterValue('title')).toBe(BROAD_FILTER);
    expect(await grid.rowCount()).toBeGreaterThan(0);
    expect(await grid.totalCount()).toBe(filteredTotal);
  });

  /**
   * A saved view stores `sort: { field, direction }`, and every other test here
   * saves a view whose sort is either absent or ascending — so a direction that
   * was dropped, or defaulted to `asc` on apply, would pass all of them. The
   * grid would come back sorted on the right column, in the wrong order, which
   * reads as "the view worked".
   *
   * This walks the one path that can tell: sort DESC, save, move away to a
   * different sort, re-apply, and assert both the URL and the rendered order.
   */
  test('a saved view restores a non-default sort direction', async ({ page }) => {
    const grid = new NebulaGridPage(page);

    await grid.goto(env.gridRoute);
    await grid.expectLoaded();

    // Descending — the direction no other test in this file captures.
    await grid.sortByUntil('Title', 'desc');
    const savedSort = await grid.currentSort();
    expect(savedSort.direction).toBe('desc');
    const descTitles = await grid.columnValues('Title');
    expect(descTitles.length).toBeGreaterThan(1);

    await grid.saveCurrentViewAs('PW Desc Sort');
    expect(await grid.listViewNames()).toContain('PW Desc Sort');

    // Move to the opposite direction so re-applying is an observable change and
    // not just the state the page already happened to be in.
    await grid.sortByUntil('Title', 'asc');
    expect((await grid.currentSort()).direction).toBe('asc');

    await grid.switchToView('PW Desc Sort');

    // The URL is what the server sorts on and what the view captured.
    const applied = await grid.currentSort();
    expect(applied.field).toBe(savedSort.field);
    expect(applied.direction).toBe('desc');

    // And the rows actually came back in that order — the URL being right while
    // the render is not would be a different bug, and this is cheap to rule out.
    expect(await grid.columnValues('Title')).toEqual(descTitles);
  });
});
