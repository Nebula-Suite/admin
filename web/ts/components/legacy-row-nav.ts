/**
 * Whole-row navigation for legacy `Widget\Grid` tables.
 *
 * A legacy grid opts into row navigation with a `rowUrl` argument on its columnSet, and
 * core's `column_set.phtml` renders that as an inline `onclick="setLocation(…)"`. The
 * Nebula override of that template did not carry it over, so on those grids the rows
 * kept their hover styling and did nothing — the Ratings manager had no way to open an
 * existing record, which is how this was found.
 *
 * The override now emits `data-row-url` instead of inline JS. NebulaGrid's own tables
 * solve this inside the component (`@click="navigateRow(...)"`), but a legacy grid is not
 * inside that scope, so this is one delegated listener on the document.
 *
 * Guards match `navigateRow` in grid.ts: never hijack a click that landed on something
 * interactive, and never fight a handler that already claimed the event — which is what
 * lets the record managers intercept these rows into a modal instead.
 */

const INTERACTIVE = 'a, button, input, select, textarea, label, [role="button"], [onclick]';

export function handleLegacyRowClick(event: MouseEvent): void {
    // Another handler (e.g. a record manager opening the row in a dialog) got there first.
    if (event.defaultPrevented) return;

    // Leave modified clicks to the browser: those mean "new tab" or "new window".
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

    const target = event.target as HTMLElement | null;
    if (!target) return;

    const row = target.closest<HTMLElement>('[data-row-url]');
    if (!row) return;

    if (target.closest(INTERACTIVE)) return;

    const url = row.dataset.rowUrl;
    if (url) window.location.href = url;
}

export function registerLegacyRowNav(): void {
    document.addEventListener('click', handleLegacyRowClick);
}
