/**
 * Record selector — pick a business record (an order, an invoice, a customer) from a dialog.
 *
 * WHY THIS IS VANILLA AND WHY IT IS A <dialog>.
 *
 * The first version of this reused `snippet/selection/search-modal.phtml`, on the reasoning that
 * reusing beats duplicating. That was the wrong component: it is `<div x-show>` + `fixed inset-0
 * z-[9999]` + a hand-rolled scrim — exactly the pattern `components/dialog.css` says the native
 * `<dialog>` primitive REPLACED. Reusing it inherited every problem the primitive does not have:
 *
 *   - a z-index fight, because the overlay competes in normal stacking order. The block builder
 *     nests it inside a `position: sticky` pane, which always creates a stacking context, so the
 *     page bar painted over the modal. A <dialog> opened with showModal() is in the TOP LAYER,
 *     where z-index does not apply and no ancestor context can trap it. That deleted a
 *     `:has([data-picker-open]) { z-index: 60 }` rule and an abandoned x-teleport attempt.
 *   - a scrim div, when ::backdrop exists.
 *   - a hand-rolled Esc handler, when `cancel` fires natively.
 *   - no focus trap and no inert background, both of which showModal() provides.
 *   - and a close path that did not work: every route out of that modal assigns `searchOpen =
 *     false`, and none of them hid it.
 *
 * There is no reactive state here — a query box, two filters, a table and a chosen id — so there
 * is no Alpine either. Delegated listeners on the document, `AbortController` for in-flight
 * searches, and the dialog element for everything an overlay needs.
 *
 * THE CONTRACT. On pick, dispatches `nebula:record-selected` from the component root, bubbling,
 * with `detail: { id, label, display }`. Nothing is written to the host; reacting is the host's
 * business, so an Alpine host (the email editor) and a plain-DOM host (the Pro block builder)
 * both work.
 */

const ROOT = '[data-nebula-record-selector]';
const DEBOUNCE_MS = 300;

/** One row of `GET nebulaemail/record/search`; see RecordFinder's RecordRow. */
export interface RecordRow {
    id?: string | number;
    label?: string;
    number?: string;
    customer?: string;
    email?: string;
    guest?: boolean;
    date?: string;
    store?: string;
    status?: string;
    status_label?: string;
    tone?: string;
    total?: string;
}

interface FilterOption {
    value: string;
    label: string;
}

/** One suggested test record: why it is worth testing, and the row to load. */
export interface Suggestion {
    key?: string;
    label?: string;
    row?: RecordRow;
}

/** The search endpoint's answer. */
export interface SearchResponse {
    items?: RecordRow[];
    suggestions?: Suggestion[];
    total?: number;
    filters?: { stores?: FilterOption[]; statuses?: FilterOption[] };
}

const TONES = new Set(['ok', 'warning', 'info', 'muted', 'error']);

/** In-flight search per root, so a fast typist never renders a stale response. */
const pending = new WeakMap<HTMLElement, AbortController>();
const timers = new WeakMap<HTMLElement, number>();

/**
 * @param root The component root.
 * @returns Its dialog, if rendered.
 */
function dialogOf(root: HTMLElement): HTMLDialogElement | null {
    return root.querySelector<HTMLDialogElement>('[data-record-dialog]');
}

/**
 * A sales document row has a number; a customer row does not.
 *
 * @param row One endpoint row.
 * @returns Whether the row is a customer.
 */
function isCustomer(row: RecordRow): boolean {
    return !row.number;
}

/**
 * The customer's name as the list shows it, guests marked.
 *
 * @param root The component root, which carries the translated "Guest".
 * @param row One endpoint row.
 * @returns The name, or the email when there is no name.
 */
function customerName(root: HTMLElement, row: RecordRow): string {
    const name = row.customer || '';
    if (!row.guest) return name || row.email || '';
    const guest = root.dataset.guestLabel || 'Guest';
    return name ? guest + ' · ' + name : guest;
}

/**
 * What the trigger reads once a row is chosen: "Order 000000196 · Emma de Vries".
 *
 * @param root The component root, which carries the record noun.
 * @param row One endpoint row.
 * @returns The trigger text.
 */
export function displayOf(root: HTMLElement, row: RecordRow): string {
    if (isCustomer(row)) return row.customer || row.email || String(row.label ?? '');
    const noun = root.dataset.recordNoun || '';
    const number = noun ? noun + ' ' + row.number : String(row.number);
    return row.customer ? number + ' · ' + row.customer : number;
}

/**
 * @param className The cell class suffix.
 * @param children Text or nodes to put in it.
 * @returns A table cell.
 */
function cell(className: string, ...children: (Node | string)[]): HTMLTableCellElement {
    const td = document.createElement('td');
    td.className = 'nebula-record-' + className;
    td.append(...children);
    return td;
}

/**
 * @param className The span class.
 * @param text Its text.
 * @returns A span.
 */
function span(className: string, text: string): HTMLSpanElement {
    const el = document.createElement('span');
    el.className = className;
    el.textContent = text;
    return el;
}

/**
 * One table row. The button in its first cell is the keyboard target and carries the option
 * testid; a click anywhere on the row picks it too.
 *
 * @param root The component root.
 * @param row One endpoint row.
 * @param selected The id currently chosen.
 * @returns The table row.
 */
function renderRow(root: HTMLElement, row: RecordRow, selected: string): HTMLTableRowElement {
    const id = String(row.id ?? '');
    const display = displayOf(root, row);

    const tr = document.createElement('tr');
    tr.className = 'nebula-record-row';
    tr.dataset.recordPick = '';
    tr.dataset.recordId = id;
    tr.dataset.recordLabel = String(row.label ?? '');
    tr.dataset.recordDisplay = display;
    if (id !== '' && id === selected) {
        tr.classList.add('is-selected');
        tr.setAttribute('aria-current', 'true');
    }

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'nebula-record-pick';
    button.dataset.testid = root.dataset.optionTestid || 'email-record-option';
    button.setAttribute('aria-label', display);

    const name = span('nebula-record-name', customerName(root, row));
    const email = span('nebula-record-email', row.email && row.customer ? row.email : '');

    if (isCustomer(row)) {
        button.append(name);
        tr.append(cell('customer', button, email));
    } else {
        button.textContent = row.number ?? '';
        tr.append(cell('number', button), cell('customer', name, email));
    }

    tr.append(cell('date', row.date ?? ''), cell('store', row.store ?? ''));

    if (!isCustomer(row)) {
        const label = row.status_label || row.status || '';
        const tone = TONES.has(row.tone ?? '') ? row.tone : 'muted';
        tr.append(
            cell('status', label ? span('nebula-chip nebula-chip-' + tone, label) : ''),
            cell('total', row.total ?? ''),
        );
    }

    return tr;
}

/**
 * Render the rows, the empty state and the "20 of N" footer.
 *
 * @param root The component root.
 * @param rows The endpoint's rows.
 * @param total How many records match in all.
 */
export function renderRows(root: HTMLElement, rows: RecordRow[], total = rows.length): void {
    const body = root.querySelector<HTMLElement>('[data-record-results]');
    const table = root.querySelector<HTMLTableElement>('[data-record-table]');
    const empty = root.querySelector<HTMLElement>('[data-record-empty]');
    const summary = root.querySelector<HTMLElement>('[data-record-summary]');
    if (!body) return;

    const selected = root.dataset.recordValue ?? '';
    body.replaceChildren(...rows.map((row) => renderRow(root, row, selected)));

    if (table) {
        table.hidden = rows.length === 0;
        table.dataset.kind = rows.length > 0 && rows.every(isCustomer) ? 'customer' : 'sales';
    }
    if (empty) empty.hidden = rows.length > 0;
    if (summary) {
        const template = root.dataset.summary || '%1 of %2';
        summary.textContent = template
            .replace('%1', String(rows.length))
            .replace('%2', String(Math.max(total, rows.length)));
        summary.hidden = rows.length === 0;
    }
}

/**
 * Render the suggested test records as chips above the list. They pick like a row does, so the
 * host hears the same `nebula:record-selected`.
 *
 * @param root The component root.
 * @param suggestions The endpoint's suggestions; none hides the group.
 */
export function renderSuggestions(root: HTMLElement, suggestions: Suggestion[] = []): void {
    const group = root.querySelector<HTMLElement>('[data-record-suggestions]');
    const list = root.querySelector<HTMLElement>('[data-record-suggestion-list]');
    if (!group || !list) return;

    const usable = suggestions.filter((s) => s.row && s.label);
    list.replaceChildren(...usable.map((s) => {
        const row = s.row as RecordRow;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'nebula-record-suggestion';
        button.dataset.recordPick = '';
        button.dataset.recordId = String(row.id ?? '');
        button.dataset.recordLabel = String(row.label ?? '');
        button.dataset.recordDisplay = displayOf(root, row);
        button.dataset.testid = 'email-record-suggestion';
        button.append(span('nebula-record-suggestion-why', s.label as string), span('nebula-record-suggestion-number', row.number ?? ''));
        return button;
    }));
    group.hidden = usable.length === 0;
}

/**
 * The store view the host is on, from the nearest `[data-record-store-id]`.
 *
 * @param root The component root.
 * @returns The store id, '0' for every store view.
 */
function hostStore(root: HTMLElement): string {
    return root.closest<HTMLElement>('[data-record-store-id]')?.dataset.recordStoreId || '0';
}

/**
 * @param select A filter select.
 * @param wanted The value to select.
 */
function selectValue(select: HTMLSelectElement, wanted: string): void {
    select.value = [...select.options].some((o) => o.value === wanted) ? wanted : (select.options[0]?.value ?? '');
}

/**
 * Fill a filter select once, from the first answer that carries its options.
 *
 * @param select The select to fill.
 * @param options The endpoint's options.
 * @param wanted The value to select once filled.
 */
function fillFilter(select: HTMLSelectElement | null, options: FilterOption[] | undefined, wanted: string): void {
    if (!select || select.dataset.filled === '1' || !options || options.length === 0) return;
    for (const option of options) {
        const el = document.createElement('option');
        el.value = option.value;
        el.textContent = option.label;
        select.append(el);
    }
    select.dataset.filled = '1';
    select.hidden = false;
    selectValue(select, wanted);
}

/**
 * Run the search for the current query and filters, and render the answer.
 *
 * @param root The component root.
 */
async function search(root: HTMLElement): Promise<void> {
    const url = root.dataset.searchUrl;
    if (!url) return;

    // Supersede whatever is in flight: the newest query is the only one whose answer is wanted.
    pending.get(root)?.abort();
    const controller = new AbortController();
    pending.set(root, controller);

    const storeSelect = root.querySelector<HTMLSelectElement>('[data-record-store]');
    const statusSelect = root.querySelector<HTMLSelectElement>('[data-record-status]');
    // Until its options arrive the store select cannot hold the host's store, so ask for that.
    const store = storeSelect?.dataset.filled === '1' ? storeSelect.value : hostStore(root);

    const params = new URLSearchParams({
        entityType: root.dataset.entityType ?? '',
        q: root.querySelector<HTMLInputElement>('[data-record-query]')?.value ?? '',
        store,
        status: statusSelect?.value ?? '',
    });

    try {
        const response = await fetch(url + '?' + params.toString(), {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            signal: controller.signal,
        });
        const data = (await response.json()) as SearchResponse;
        fillFilter(storeSelect, data.filters?.stores, store);
        fillFilter(statusSelect, data.filters?.statuses, '');
        const rows = Array.isArray(data.items) ? data.items : [];
        renderRows(root, rows, Number(data.total ?? rows.length));
        renderSuggestions(root, Array.isArray(data.suggestions) ? data.suggestions : []);
    } catch (error) {
        // An abort is this component superseding itself, not a failure.
        if ((error as Error)?.name === 'AbortError') return;
        renderRows(root, []);
        renderSuggestions(root, []);
    }
}

/**
 * @param root The component root.
 */
function open(root: HTMLElement): void {
    const dialog = dialogOf(root);
    if (!dialog || dialog.open) return;

    const input = root.querySelector<HTMLInputElement>('[data-record-query]');
    if (input) input.value = '';

    // The store follows the host every time the picker opens; the status starts at any.
    const storeSelect = root.querySelector<HTMLSelectElement>('[data-record-store]');
    if (storeSelect?.dataset.filled === '1') selectValue(storeSelect, hostStore(root));
    const statusSelect = root.querySelector<HTMLSelectElement>('[data-record-status]');
    if (statusSelect) statusSelect.value = '';

    renderRows(root, []);
    renderSuggestions(root, []);

    // showModal(), not show(): the top layer, ::backdrop, Esc and the inert background all come
    // from it. See components/dialog.css.
    dialog.showModal();
    input?.focus();
    void search(root);
}

/**
 * @param root The component root.
 * @param row The picked row.
 */
function pick(root: HTMLElement, row: HTMLElement): void {
    const id = row.dataset.recordId ?? '';
    const label = row.dataset.recordLabel ?? '';
    const display = row.dataset.recordDisplay || label;

    root.dataset.recordValue = id;
    const current = root.querySelector<HTMLElement>('[data-record-current]');
    const buttonLabel = root.querySelector<HTMLElement>('[data-record-button-label]');
    if (current) {
        current.textContent = id ? display : '';
        current.hidden = !id;
    }
    if (buttonLabel) buttonLabel.hidden = Boolean(id);

    dialogOf(root)?.close();
    root.dispatchEvent(new CustomEvent('nebula:record-selected', {
        bubbles: true,
        detail: { id, label, display },
    }));
}

/**
 * @param root The component root.
 */
function debounceSearch(root: HTMLElement): void {
    window.clearTimeout(timers.get(root));
    timers.set(root, window.setTimeout(() => void search(root), DEBOUNCE_MS));
}

/** Wire the delegated listeners every record selector on the page shares. */
export function registerRecordSelector(): void {
    document.addEventListener('click', (event) => {
        const target = event.target as HTMLElement | null;
        if (!target) return;

        const trigger = target.closest<HTMLElement>('[data-record-trigger]');
        if (trigger) {
            const root = trigger.closest<HTMLElement>(ROOT);
            if (root) open(root);
            return;
        }

        const row = target.closest<HTMLElement>('[data-record-pick]');
        if (row) {
            const root = row.closest<HTMLElement>(ROOT);
            if (root) pick(root, row);
            return;
        }

        if (target.closest('[data-record-close]')) {
            target.closest<HTMLElement>(ROOT)?.querySelector<HTMLDialogElement>('[data-record-dialog]')?.close();
        }
    });

    // Clicking the backdrop closes. On a <dialog> the backdrop click lands on the dialog itself,
    // so this is the whole implementation — no scrim element, no outside-click bookkeeping.
    document.addEventListener('click', (event) => {
        const dialog = event.target as HTMLElement;
        if (dialog instanceof HTMLDialogElement && dialog.matches('[data-record-dialog]')) {
            dialog.close();
        }
    });

    document.addEventListener('input', (event) => {
        const input = (event.target as HTMLElement)?.closest<HTMLElement>('[data-record-query]');
        if (!input) return;
        const root = input.closest<HTMLElement>(ROOT);
        if (root) debounceSearch(root);
    });

    document.addEventListener('change', (event) => {
        const select = (event.target as HTMLElement)?.closest<HTMLElement>('[data-record-store], [data-record-status]');
        if (!select) return;
        const root = select.closest<HTMLElement>(ROOT);
        if (root) void search(root);
    });
}
