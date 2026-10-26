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
 * There is no reactive state here — a query box, a list, and a chosen id — so there is no Alpine
 * either. Delegated listeners on the document, `AbortController` for in-flight searches, and the
 * dialog element for everything an overlay needs.
 *
 * THE CONTRACT. On pick, dispatches `nebula:record-selected` from the component root, bubbling,
 * with `detail: { id, label }`. Nothing is written to the host; reacting is the host's business,
 * so an Alpine host (the email editor) and a plain-DOM host (the Pro block builder) both work.
 */

const ROOT = '[data-nebula-record-selector]';
const DEBOUNCE_MS = 300;

interface RecordRow {
    id?: string | number;
    label?: string;
}

/** In-flight search per root, so a fast typist never renders a stale response. */
const pending = new WeakMap<HTMLElement, AbortController>();
const timers = new WeakMap<HTMLElement, number>();

function dialogOf(root: HTMLElement): HTMLDialogElement | null {
    return root.querySelector<HTMLDialogElement>('[data-record-dialog]');
}

function renderRows(root: HTMLElement, rows: RecordRow[]): void {
    const list = root.querySelector<HTMLElement>('[data-record-results]');
    const empty = root.querySelector<HTMLElement>('[data-record-empty]');
    if (!list) return;

    list.replaceChildren(
        ...rows.map((row) => {
            const li = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'nebula-picker-row w-full text-left';
            button.dataset.recordPick = '';
            button.dataset.recordId = String(row.id ?? '');
            button.dataset.recordLabel = String(row.label ?? '');
            button.dataset.testid = root.dataset.optionTestid || 'email-record-option';
            button.textContent = String(row.label ?? '');
            li.appendChild(button);
            return li;
        }),
    );
    if (empty) empty.hidden = rows.length > 0;
}

async function search(root: HTMLElement): Promise<void> {
    const url = root.dataset.searchUrl;
    if (!url) return;

    // Supersede whatever is in flight: the newest query is the only one whose answer is wanted.
    pending.get(root)?.abort();
    const controller = new AbortController();
    pending.set(root, controller);

    const query = root.querySelector<HTMLInputElement>('[data-record-query]')?.value ?? '';
    const params = new URLSearchParams({ entityType: root.dataset.entityType ?? '', q: query });

    try {
        const response = await fetch(url + '?' + params.toString(), {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            signal: controller.signal,
        });
        const data = (await response.json()) as { items?: RecordRow[] };
        renderRows(root, Array.isArray(data.items) ? data.items : []);
    } catch (error) {
        // An abort is this component superseding itself, not a failure.
        if ((error as Error)?.name === 'AbortError') return;
        renderRows(root, []);
    }
}

function open(root: HTMLElement): void {
    const dialog = dialogOf(root);
    if (!dialog || dialog.open) return;

    const input = root.querySelector<HTMLInputElement>('[data-record-query]');
    if (input) input.value = '';
    renderRows(root, []);

    // showModal(), not show(): the top layer, ::backdrop, Esc and the inert background all come
    // from it. See components/dialog.css.
    dialog.showModal();
    input?.focus();
    void search(root);
}

function pick(root: HTMLElement, button: HTMLElement): void {
    const id = button.dataset.recordId ?? '';
    const label = button.dataset.recordLabel ?? '';

    const current = root.querySelector<HTMLElement>('[data-record-current]');
    if (current) {
        current.textContent = id ? '· ' + id : '';
        current.hidden = !id;
    }

    dialogOf(root)?.close();
    root.dispatchEvent(new CustomEvent('nebula:record-selected', {
        bubbles: true,
        detail: { id, label },
    }));
}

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
        if (!root) return;
        window.clearTimeout(timers.get(root));
        timers.set(root, window.setTimeout(() => void search(root), DEBOUNCE_MS));
    });
}
