import { expect, type Page, type Locator } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * Page object for a Nebula-rendered admin grid.
 *
 * The grid is SERVER-RENDERED: rows come from the block, and the root element is
 * `<div id="nebula-grid-<gridId>" x-data="nebulaGrid(...)">` (there is no
 * `.nebula-grid` class). Filtering/sort/pagination/saved-view-apply all navigate
 * via full page reload with query params rather than XHR — EXCEPT saved-view
 * save/rename/delete/setDefault, which are `fetch()` calls that splice a
 * refreshed view list into Alpine state in place (see
 * src/theme-adminhtml-nebula/web/ts/grid.ts).
 */
export class NebulaGridPage {
  readonly root: Locator = this.page.locator('[id^="nebula-grid-"]').first();
  readonly table: Locator = this.root.locator('table').first();
  readonly rows: Locator = this.root.locator('tbody tr');
  // Empty state renders the "No records found" copy inside a spanning <td>.
  readonly emptyState: Locator = this.root.getByText('No records found');
  // "Showing X to Y of Z" pagination summary (grid/pagination.phtml).
  readonly paginationSummary: Locator = this.root.locator('p').filter({ hasText: 'Showing' });
  // "<page> / <totalPages>" indicator between the pagination nav arrows.
  //
  // Anchored on the pager's own class inside the nav, not on a text regex. The template renders
  // the number pair across three lines, and `getByText` with a regex matches raw textContent
  // rather than the normalised string, so an anchored `^\d+ / \d+$` never matched. The same class
  // also labels the three numbers in the "Showing X to Y of Z" summary, hence the `nav` scope.
  readonly pageIndicator: Locator = this.root.locator('nav .nebula-grid__pager-current');

  // Views dropdown (grid.phtml). The toggle is matched by its aria-label, not
  // its "Views" text — the admin left nav has an unrelated "Views" link, so
  // plain text is not unique on the page. The panel is the toggle's next
  // sibling <div> (x-show, no other id/class hook to anchor on).
  readonly viewsToggle: Locator = this.root.getByRole('button', { name: 'Saved views' });
  readonly viewsPanel: Locator = this.viewsToggle.locator('xpath=following-sibling::div[1]');
  readonly newViewNameInput: Locator = this.viewsPanel.getByPlaceholder('Save current as...');
  readonly saveViewButton: Locator = this.viewsPanel.getByRole('button', { name: 'Save', exact: true });

  constructor(private readonly page: Page) {}

  async goto(route: string): Promise<void> {
    await this.page.goto(adminUrl(route), { waitUntil: 'domcontentloaded' });
  }

  async expectLoaded(): Promise<void> {
    await expect(this.root).toBeVisible();
    await expect(this.table).toBeVisible();
  }

  /** Data rows currently rendered (0 when the empty state shows). */
  async rowCount(): Promise<number> {
    if (await this.emptyState.count()) {
      return 0;
    }
    // tbody contains data rows (the empty-state is a single spanning row).
    return this.rows.count();
  }

  /** The grand total from the "Showing X to Y of Z" summary (0 when it isn't rendered — no rows). */
  async totalCount(): Promise<number> {
    if (!(await this.paginationSummary.count())) {
      return 0;
    }
    const text = (await this.paginationSummary.textContent()) ?? '';
    const match = text.replace(/\s+/g, ' ').match(/of\s+(\d+)/);
    return match ? parseInt(match[1], 10) : 0;
  }

  // --- Filters --------------------------------------------------------------

  /** The header filter `<input>` for a text-filterable column (grid/filters.phtml). */
  filterInput(column: string): Locator {
    return this.root.locator(`th[data-col="${column}"] input[type="text"]`);
  }

  /** Types into a column's text filter and submits it (Enter -> applyAllFilters()). */
  async applyTextFilter(column: string, value: string): Promise<void> {
    const input = this.filterInput(column);
    await input.fill(value);
    await input.press('Enter');
    await this.expectLoaded();
  }

  /** The value currently shown in a column's text filter input. */
  async getFilterValue(column: string): Promise<string> {
    return this.filterInput(column).inputValue();
  }

  /** Clicks the toolbar "Clear filters" link (only rendered while a filter is active). */
  async clearFilters(): Promise<void> {
    await this.root.getByRole('link', { name: 'Clear filters' }).click();
    await this.expectLoaded();
  }

  // --- Sort / pagination ------------------------------------------------------

  /** Clicks a sortable column header by its label (grid/header.phtml). */
  async sortBy(columnLabel: string): Promise<void> {
    // The saved views menu stays open after a save and covers the header row.
    if (await this.viewsPanel.isVisible()) {
      await this.page.keyboard.press('Escape');
      await expect(this.viewsPanel).toBeHidden();
    }
    await this.root.locator('thead').getByRole('link', { name: columnLabel }).click();
    await this.expectLoaded();
  }

  /**
   * Current sort field + direction, read from the URL rather than the DOM.
   * That is deliberate: the URL is what a saved view captures and what the
   * server sorts on, so asserting it is asserting the thing that round-trips.
   * Both are null on an unsorted grid.
   *
   * Read from the path AND the query, because the grid uses both: anything the
   * client sets rides the query string, and every server-built link (sort
   * headers, pagination, page size) is path style, `/sort/title/dir/desc/`.
   * Reading only the query returned null after any sort, which is how the
   * saved-view sort defect stayed invisible — this helper agreed with the code
   * it was meant to be checking.
   */
  async currentSort(): Promise<{ field: string | null; direction: string | null }> {
    const url = new URL(this.page.url());
    const read = (name: string): string | null => {
      const fromQuery = url.searchParams.get(name);
      if (fromQuery !== null) {
        return fromQuery;
      }
      const segments = url.pathname.split('/').filter((segment) => segment !== '');
      for (let i = segments.length - 2; i >= 0; i -= 1) {
        if (segments[i] === name) {
          return decodeURIComponent(segments[i + 1]!);
        }
      }
      return null;
    };

    return { field: read('sort'), direction: read('dir') };
  }

  /**
   * Sort by a column header until the direction matches, clicking at most
   * twice. A header link toggles asc -> desc, so reaching `desc` from an
   * unsorted grid needs two clicks and reaching it from `asc` needs one.
   */
  async sortByUntil(columnLabel: string, direction: 'asc' | 'desc'): Promise<void> {
    for (let attempt = 0; attempt < 2; attempt++) {
      const current = await this.currentSort();
      if (current.direction === direction) {
        return;
      }
      await this.sortBy(columnLabel);
    }
    expect((await this.currentSort()).direction).toBe(direction);
  }

  /** Cell text for one column, in row order, for asserting the applied order. */
  async columnValues(columnLabel: string): Promise<string[]> {
    const headers = await this.root.locator('thead th').allTextContents();
    const index = headers.findIndex((h) => h.trim().startsWith(columnLabel));
    expect(index, `column "${columnLabel}" not found in ${JSON.stringify(headers)}`).toBeGreaterThan(-1);

    return this.rows.locator(`td:nth-child(${index + 1})`).allTextContents();
  }

  /** Clicks the "Next page" pagination link. */
  async nextPage(): Promise<void> {
    await this.root.getByTitle('Next page').click();
    await this.expectLoaded();
  }

  /** Current page / total pages, read from the "<page> / <totalPages>" indicator. */
  async currentPage(): Promise<{ page: number; totalPages: number }> {
    const text = (await this.pageIndicator.textContent()) ?? '';
    const match = text.match(/(\d+)\s*\/\s*(\d+)/);
    return { page: match ? parseInt(match[1], 10) : 0, totalPages: match ? parseInt(match[2], 10) : 0 };
  }

  /** Changes the "Items per page" toolbar select. */
  async setPageSize(size: number): Promise<void> {
    await this.root.getByLabel('Items per page').selectOption(String(size));
    await this.expectLoaded();
  }

  // --- Saved views ------------------------------------------------------------

  /** Opens the Views dropdown (no-op if it is already open). */
  async openViewsMenu(): Promise<void> {
    // A click in a Nebula dialog closes the menu (click.outside), but the panel stays
    // visible for its leave transition, so visibility cannot tell open from closing.
    if ((await this.viewsToggle.getAttribute('aria-expanded')) !== 'true') {
      await this.viewsToggle.click();
    }
    await expect(this.viewsToggle).toHaveAttribute('aria-expanded', 'true');
    await expect(this.viewsPanel).toBeVisible();
  }

  /**
   * The row `<div>` for a saved view by name: the wrapper around its name
   * button and its Set default/Rename/Delete actions (grid.phtml's `x-for`
   * template). There is no per-row id/data attribute, so this anchors on the
   * row's own name button (unique per view) and matches the row container.
   *
   * Anchored on the panel's own component classes rather than on utilities.
   * `div.rounded` and `button.flex-1` used to select these, and both stopped
   * matching when the grid took ownership of its markup: a utility class is a
   * detail of how something looks, and a test that depends on one is asserting
   * on the styling rather than on the thing.
   */
  private viewRow(name: string): Locator {
    return this.viewsPanel
      .locator('.nebula-grid__view')
      .filter({ has: this.page.getByRole('button', { name, exact: true }) });
  }

  /** Names of every saved view currently listed in the dropdown. */
  async listViewNames(): Promise<string[]> {
    await this.openViewsMenu();
    const names = await this.viewsPanel.locator('.nebula-grid__view-name').allTextContents();
    return names.map((name) => name.trim());
  }

  /** Types a name into "Save current as..." and clicks Save (captures the live filter/sort/pageSize state). */
  async saveCurrentViewAs(name: string): Promise<void> {
    await this.openViewsMenu();
    await this.newViewNameInput.fill(name);
    await this.saveViewButton.click();
    await expect(this.viewsPanel.getByRole('button', { name, exact: true })).toBeVisible();
  }

  /** Clicks a saved view's name, applying its filters/sort/pageSize (navigates). */
  async switchToView(name: string): Promise<void> {
    await this.openViewsMenu();
    await this.viewRow(name).getByRole('button', { name, exact: true }).click();
    await this.expectLoaded();
  }

  /** Marks a saved view as the (single) default for this grid; asserts its star marker appears. */
  async setViewDefault(name: string): Promise<void> {
    await this.openViewsMenu();
    const row = this.viewRow(name);
    await row.getByRole('button', { name: 'Set default' }).click();
    await expect(row.getByText('★')).toBeVisible();
  }

  /** Renames a saved view through the Nebula prompt dialog (`Nebula.prompt`). */
  async renameView(oldName: string, newName: string): Promise<void> {
    await this.openViewsMenu();
    await this.viewRow(oldName).getByRole('button', { name: 'Rename' }).click();
    const dialog = this.page.locator('#nebula-prompt-dialog');
    await dialog.locator('[data-nebula-prompt-input]').fill(newName);
    await dialog.locator('button[type="submit"]').click();
    await this.openViewsMenu();
    await expect(this.viewsPanel.getByRole('button', { name: newName, exact: true })).toBeVisible();
  }

  /** Deletes a saved view through the Nebula confirm dialog (`Nebula.confirm`). */
  async deleteView(name: string): Promise<void> {
    await this.openViewsMenu();
    const row = this.viewRow(name);
    await row.getByRole('button', { name: 'Delete' }).click();
    await this.page.locator('#nebula-confirm-dialog [data-nebula-confirm-confirm]').click();
    await this.openViewsMenu();
    await expect(row).toHaveCount(0);
  }

  /** Cleanup helper: deletes a view only if it currently exists (idempotent across re-runs). */
  async deleteViewIfExists(name: string): Promise<void> {
    await this.openViewsMenu();
    if (await this.viewRow(name).count()) {
      await this.deleteView(name);
    }
  }
}
