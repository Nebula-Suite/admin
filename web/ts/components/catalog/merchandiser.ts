/**
 * `nebulaMerchandiser` — the category merchandising grid.
 *
 * Drag, nudge, type a position, add, remove, save. Product search is the shared
 * picker (`NebulaComponent::snippet/selection.phtml` in `emit_only` mode), which
 * dispatches `nebula-selection:pick`; this component only decides what "added"
 * means. It is deliberately not a second search UI. The server half is
 * `Nebula_Merchandiser`; this file never writes a membership list, only
 * a diff of what the person actually did.
 *
 * ## Positions and paging, the one rule worth reading
 *
 * A category is paged, and `position` is a category-wide number, so reordering
 * cards on page 3 must not disturb pages 1, 2 or 4. The rule is:
 * **reordering redistributes the positions the visible rows already occupied.**
 * Take the positions the page arrived with, sort them ascending, and hand them
 * out in the new visual order. The page keeps its own band of the sequence and
 * nothing outside it moves.
 *
 * Drag only sees the visible page, so a card cannot be dragged from page 3 to
 * page 1. "Move to position" covers that: it sends the product and a rank in the
 * whole category, and the server works out the positions (`move` in the save
 * diff), so no page has to be loaded and nothing outside the move is renumbered.
 *
 * The band rule also copes with what Magento actually stores. Positions may be
 * duplicated, zero or negative (the sample data ships a category running from
 * -339). Redistributing preserves whatever ambiguity was already there rather
 * than inventing an order and calling it the merchant's.
 */

import { t } from '../../i18n';

export interface MerchandiserRow {
    id: number;
    sku: string;
    name: string;
    price: number | null;
    thumbnail: string;
    position: number;
    /** Place in the whole category; absent on servers that do not send it. */
    rank?: number;
    status: number;
    visibility: number;
    qty: number | null;
    in_stock: boolean;
    type_id?: string;
    assigned?: boolean;
    /** Contributed by server-side card badge providers; `tone` is a bare chip tone (`info`). */
    badges?: { label: string; tone: string }[];
}

export interface MerchandiserPreferences {
    grid_columns: number;
    page_size: number;
    search_min_query_length: number;
    add_to_top: boolean;
    search_include_assigned: boolean;
    search_include_disabled: boolean;
    search_include_invisible: boolean;
}

/** What the global config allows; a switch it has off cannot be turned on per admin. */
export interface MerchandiserLimits {
    search_min_query_length: number;
    search_include_assigned: boolean;
    search_include_disabled: boolean;
    search_include_invisible: boolean;
}

export interface MerchandiserConfig {
    categoryId: number;
    storeId: number;
    formKey: string;
    urls: {
        page: string;
        search: string;
        save: string;
        bulk: string;
        preferences: string;
    };
    items: MerchandiserRow[];
    total: number;
    page: number;
    preferences: MerchandiserPreferences;
    limits: MerchandiserLimits;
    strategies: Record<string, string>;
}

/** The shape every merchandiser endpoint answers with. */
/** What the write endpoints say about when a shopper sees the save. */
interface StorefrontFreshness {
    /** 'current' (nothing to say), 'pending' (cron will pick it up), 'stalled' (nothing will). */
    state: string;
    message: string;
}

interface MerchandiserResponse {
    success?: boolean;
    message?: string;
    storefront?: StorefrontFreshness;
    preferences?: MerchandiserPreferences;
    rows?: PagePayload;
    items?: MerchandiserRow[];
    total?: number;
    tooShort?: boolean;
}

interface PagePayload {
    items?: MerchandiserRow[];
    total?: number;
    page?: number;
}

interface DiffPayload {
    moved: Record<number, number>;
    added: Record<number, number>;
    removed: number[];
}

/** A step on the undo stack: the visible order and the removals at that moment. */
interface Snapshot {
    items: MerchandiserRow[];
    removed: number[];
    added: number[];
}

/** Only the two indices matter here; Sortable's own event carries much more. */
interface SortableDragEvent {
    oldIndex?: number | undefined;
    newIndex?: number | undefined;
}

/** The Alpine magics the "Move to position" dialog needs. */
interface MoveScope {
    $refs: { moveDialog?: HTMLDialogElement; moveInput?: HTMLInputElement };
    $nextTick(callback: () => void): void;
}

const VISIBILITY_NOT_INDIVIDUALLY = 1;
const STATUS_DISABLED = 2;

/**
 * Product types worth naming on a card. `simple` is deliberately absent: it is
 * the default and saying so on every card is noise.
 */
const TYPE_LABELS: Record<string, string> = {
    configurable: 'Configurable',
    bundle: 'Bundle',
    grouped: 'Grouped',
    virtual: 'Virtual',
    downloadable: 'Downloadable',
};

/**
 * Redistribute a page's own positions over its new visual order.
 *
 * **The band is forced strictly ascending first, and that is not a detail.**
 * Magento lets several products share a position — category 8 of the Luma
 * sample data has twelve products sitting on position 0 — and a band with ties
 * cannot express an order at all. Handing out `[0, 0, 0]` means the server
 * re-reads the page ordered by `(position, product_id)` and the card the person
 * dropped lands somewhere else entirely. An earlier version preserved ragged
 * bands on purpose, with a test asserting it; that test was encoding a rule that
 * produced an unorderable result, and the end-to-end suite caught it.
 *
 * Ties are pushed apart by the minimum that makes the sequence strict, so the
 * band still starts where it started and products outside the page are
 * disturbed as little as possible. `Renumber` is the way to make a whole
 * category dense on purpose.
 *
 * Exported because it is the whole correctness argument of this component and
 * deserves to be tested without a DOM.
 */
export function redistribute(items: MerchandiserRow[], band: number[]): MerchandiserRow[] {
    const sorted = [...band].sort((a, b) => a - b);
    for (let i = 1; i < sorted.length; i += 1) {
        if (sorted[i]! <= sorted[i - 1]!) {
            sorted[i] = sorted[i - 1]! + 1;
        }
    }

    return items.map((item, index) => ({
        ...item,
        position: sorted[index] ?? item.position,
    }));
}

/**
 * The "you have unsaved drag order" guard, asked in the admin's own dialog.
 *
 * Two call sites word it identically, so it is one function rather than two copies
 * of a four-line options object (#90).
 *
 * @returns {Promise<boolean>} True to discard and continue.
 */
async function confirmDiscard(): Promise<boolean> {
    return await window.Nebula?.confirm?.({
        title: t('Discard your unsaved changes?'),
        message: t('The order you arranged will be lost.'),
        confirmText: t('Discard'),
        danger: true,
    }) ?? false;
}

export function createMerchandiser(config: MerchandiserConfig) {
    return {
        categoryId: config.categoryId,
        storeId: config.storeId,
        urls: config.urls,
        strategies: config.strategies ?? {},

        items: [...(config.items ?? [])] as MerchandiserRow[],
        total: config.total ?? 0,
        page: config.page ?? 1,
        prefs: { ...config.preferences } as MerchandiserPreferences,
        limits: { ...config.limits } as MerchandiserLimits,

        /** Positions and membership as this page arrived from the server. */
        baseline: new Map<number, number>(),
        /** The band of positions this page owns; drag redistributes these. */
        band: [] as number[],
        removed: [] as number[],
        added: [] as number[],

        undoStack: [] as Snapshot[],
        redoStack: [] as Snapshot[],

        /** The card the "Move to position" dialog is open for, and the rank typed into it. */
        moveTarget: null as MerchandiserRow | null,
        moveRank: '' as string,

        /** Ids of the selected cards on this page, and the card a shift-click ranges from. */
        selected: [] as number[],
        selectAnchor: null as number | null,
        /** The rank typed into the bulk "Move to position" control. */
        bulkRank: '1' as string,

        query: '',
        appliedQuery: '',
        searchTimer: 0 as number,

        saving: false,
        message: '',
        announcement: '',
        // Separate from `message`, which is the error channel. A save that
        // worked and is merely not visible yet is not an error, and rendering
        // it as one teaches people to distrust the red box that means a real
        // failure.
        storefront: { state: '', message: '' } as StorefrontFreshness,
        sortable: null as { destroy?: () => void } | null,

        init(): void {
            this.snapshotBaseline();
            this.initSortable();
            this.guardUnload();
        },

        // --- state -----------------------------------------------------------

        snapshotBaseline(): void {
            this.baseline = new Map(this.items.map((i) => [i.id, i.position]));
            this.band = this.items.map((i) => i.position);
            this.removed = [];
            this.added = [];
            this.undoStack = [];
            this.redoStack = [];
            this.clearSelection();
        },

        get dirty(): boolean {
            if (this.removed.length > 0 || this.added.length > 0) {
                return true;
            }

            return this.items.some((i) => this.baseline.get(i.id) !== i.position);
        },

        get totalPages(): number {
            return Math.max(1, Math.ceil(this.total / this.prefs.page_size));
        },

        get changeSummary(): string {
            const moved = this.items.filter(
                (i) => !this.added.includes(i.id) && this.baseline.get(i.id) !== i.position,
            ).length;

            return t('%1 moved, %2 added, %3 removed', moved, this.added.length, this.removed.length);
        },

        // --- history ---------------------------------------------------------

        pushHistory(): void {
            this.undoStack.push({
                items: this.items.map((i) => ({ ...i })),
                removed: [...this.removed],
                added: [...this.added],
            });
            this.redoStack = [];
        },

        undo(): void {
            const previous = this.undoStack.pop();
            if (!previous) return;

            this.redoStack.push({
                items: this.items.map((i) => ({ ...i })),
                removed: [...this.removed],
                added: [...this.added],
            });
            this.applySnapshot(previous);
            this.announce(t('Undone.'));
        },

        redo(): void {
            const next = this.redoStack.pop();
            if (!next) return;

            this.undoStack.push({
                items: this.items.map((i) => ({ ...i })),
                removed: [...this.removed],
                added: [...this.added],
            });
            this.applySnapshot(next);
            this.announce(t('Redone.'));
        },

        applySnapshot(snapshot: Snapshot): void {
            this.items = snapshot.items.map((i) => ({ ...i }));
            this.removed = [...snapshot.removed];
            this.added = [...snapshot.added];
            this.pruneSelection();
        },

        // --- reordering -------------------------------------------------------

        /** Sortable moved a card; `items` is re-derived from the DOM order. */
        onDragEnd(from: number, to: number): void {
            if (from === to || from < 0 || to < 0) return;

            this.pushHistory();
            const next = [...this.items];
            const [moved] = next.splice(from, 1);
            if (!moved) return;
            next.splice(to, 0, moved);
            this.items = redistribute(next, this.band);
            this.announce(t('%1 moved to position %2 of %3.', moved.name, to + 1, this.items.length));
        },

        /** Keyboard and the up/down buttons. */
        nudge(index: number, delta: number): void {
            const target = index + delta;
            if (target < 0 || target >= this.items.length) return;

            this.onDragEnd(index, target);
        },

        /**
         * Typing a position number. The value is a rank within the page, not a
         * raw `position` column: asking someone to type 273 to mean "third" is
         * how the old grid was used and nobody enjoyed it.
         */
        setRank(index: number, value: string | number): void {
            const rank = Math.max(1, Math.min(parseInt(String(value), 10) || 1, this.items.length));
            this.onDragEnd(index, rank - 1);
        },

        // --- membership --------------------------------------------------------

        removeProduct(id: number): void {
            this.removeProducts([id]);
        },

        /** One history step however many cards go, so one Undo brings them all back. */
        removeProducts(ids: number[]): void {
            const gone = this.items.filter((i) => ids.includes(i.id));
            if (gone.length === 0) return;

            this.pushHistory();
            this.items = this.items.filter((i) => !ids.includes(i.id));

            for (const { id } of gone) {
                if (this.added.includes(id)) {
                    // Never assigned in the first place: drop it, do not ask the
                    // server to delete a row that does not exist.
                    this.added = this.added.filter((a) => a !== id);
                } else if (!this.removed.includes(id)) {
                    this.removed.push(id);
                }
            }
            this.pruneSelection();

            this.announce(
                gone.length === 1
                    ? t('%1 removed from the category.', gone[0]!.name)
                    : t('%1 products removed from the category.', gone.length),
            );
        },

        addProduct(row: MerchandiserRow): void {
            if (this.items.some((i) => i.id === row.id)) {
                this.announce(t('%1 is already in this category.', row.name));
                return;
            }

            this.pushHistory();
            this.removed = this.removed.filter((r) => r !== row.id);
            if (!this.added.includes(row.id)) {
                this.added.push(row.id);
            }

            const positions = this.items.map((i) => i.position);
            const placed: MerchandiserRow = {
                ...row,
                position: this.prefs.add_to_top
                    ? Math.min(...positions, 1) - 1
                    : Math.max(...positions, 0) + 1,
            };

            this.items = this.prefs.add_to_top ? [placed, ...this.items] : [...this.items, placed];
            this.band = this.items.map((i) => i.position);
            this.total += 1;
            this.announce(t('%1 added to the category.', row.name));
        },

        // --- selection ---------------------------------------------------------

        /** The selected cards in grid order. Bulk actions, Pro's included, read this. */
        get selectedRows(): MerchandiserRow[] {
            return this.items.filter((i) => this.selected.includes(i.id));
        },

        get allSelected(): boolean {
            return this.items.length > 0 && this.selected.length === this.items.length;
        },

        isSelected(id: number): boolean {
            return this.selected.includes(id);
        },

        /** A shift-click selects everything between the last clicked card and this one. */
        toggleSelect(id: number, range = false): void {
            const anchor = this.selectAnchor === null
                ? -1
                : this.items.findIndex((i) => i.id === this.selectAnchor);
            const index = this.items.findIndex((i) => i.id === id);

            if (range && anchor >= 0 && index >= 0) {
                const [from, to] = anchor < index ? [anchor, index] : [index, anchor];
                const span = this.items.slice(from, to + 1).map((i) => i.id);
                this.selected = [...new Set([...this.selected, ...span])];
            } else if (this.selected.includes(id)) {
                this.selected = this.selected.filter((s) => s !== id);
            } else {
                this.selected = [...this.selected, id];
            }

            this.selectAnchor = id;
            this.announce(t('%1 selected.', this.selected.length));
        },

        toggleSelectAll(): void {
            this.selected = this.allSelected ? [] : this.items.map((i) => i.id);
            this.selectAnchor = null;
            this.announce(t('%1 selected.', this.selected.length));
        },

        clearSelection(): void {
            this.selected = [];
            this.selectAnchor = null;
        },

        /** Drop ids that left the page (removed, or undone away). */
        pruneSelection(): void {
            this.selected = this.selected.filter((id) => this.items.some((i) => i.id === id));
        },

        /**
         * Move the selected cards, keeping their relative order, so the first of them
         * lands at this rank within the page. One history step.
         *
         * @param value the rank typed in, 1-based
         */
        moveSelected(value: string | number): void {
            const block = this.selectedRows;
            if (block.length === 0) return;

            const rest = this.items.filter((i) => !this.selected.includes(i.id));
            const rank = Math.max(1, Math.min(parseInt(String(value), 10) || 1, rest.length + 1));
            const next = [...rest.slice(0, rank - 1), ...block, ...rest.slice(rank - 1)];
            if (next.every((item, index) => item.id === this.items[index]?.id)) return;

            this.pushHistory();
            this.items = redistribute(next, this.band);
            this.announce(t('%1 products moved to position %2.', block.length, rank));
        },

        removeSelected(): void {
            this.removeProducts([...this.selected]);
        },

        // --- moving across pages ------------------------------------------------

        openMove(item: MerchandiserRow): void {
            this.moveTarget = item;
            this.moveRank = String(this.rankOf(item));
            const scope = this as unknown as MoveScope;
            scope.$nextTick(() => {
                scope.$refs.moveDialog?.showModal();
                scope.$refs.moveInput?.select();
            });
        },

        closeMove(): void {
            (this as unknown as Partial<MoveScope>).$refs?.moveDialog?.close();
            this.moveTarget = null;
        },

        /** The rank in the whole category of a card on the current page. */
        rankOf(item: MerchandiserRow): number {
            return item.rank ?? (this.page - 1) * this.prefs.page_size + this.items.indexOf(item) + 1;
        },

        /** Debounced: reload the first page of whatever matches the filter box. */
        onFilterInput(): void {
            clearTimeout(this.searchTimer);
            this.searchTimer = window.setTimeout(() => void this.applyFilter(), 250);
        },

        async applyFilter(): Promise<void> {
            if (this.dirty && !(await confirmDiscard())) {
                this.query = this.appliedQuery;
                return;
            }

            await this.load(1);
        },

        /**
         * Show the rows a write returned, or re-read the filtered page: the write
         * endpoints know nothing of the filter and would answer with the unfiltered page.
         */
        async showRows(rows: PagePayload): Promise<void> {
            if (this.appliedQuery === '') {
                this.hydrate(rows);
                return;
            }

            await this.load(this.page);
        },

        /**
         * Move the product to a rank in the whole category. Pending edits on this page are
         * saved first so the move lands on what the person is looking at, then the page is
         * re-read from the database like any other save.
         */
        async confirmMove(): Promise<void> {
            const target = this.moveTarget;
            if (!target || this.saving) return;

            const rank = Math.max(1, Math.min(parseInt(this.moveRank, 10) || 1, this.total));
            if (rank === this.rankOf(target)) {
                this.closeMove();
                return;
            }

            if (this.dirty) {
                await this.save();
                if (this.message) return;
            }

            this.saving = true;
            this.message = '';
            this.storefront = { state: '', message: '' };

            try {
                const data = await this.post(this.urls.save, {
                    category_id: this.categoryId,
                    page: this.page,
                    page_size: this.prefs.page_size,
                    move: { [target.id]: rank },
                });

                if (!data.success) {
                    this.message = data.message ?? t('Something went wrong.');
                    return;
                }

                await this.showRows(data.rows ?? {});
                this.reportStorefront(data);
                this.announce(t('%1 moved to position %2 of %3.', target.name, rank, this.total));
                this.closeMove();
            } catch {
                this.message = t('Something went wrong.');
            } finally {
                this.saving = false;
            }
        },

        // --- persistence ----------------------------------------------------------

        /**
         * What changed, and nothing else. `removed` is the only key that can
         * delete, which is the whole point of this endpoint existing.
         */
        diff(): DiffPayload {
            const moved: Record<number, number> = {};
            const added: Record<number, number> = {};

            for (const item of this.items) {
                if (this.added.includes(item.id)) {
                    added[item.id] = item.position;
                } else if (this.baseline.get(item.id) !== item.position) {
                    moved[item.id] = item.position;
                }
            }

            return { moved, added, removed: [...this.removed] };
        },

        async save(): Promise<void> {
            if (this.saving || !this.dirty) return;

            this.saving = true;
            this.message = '';
            this.storefront = { state: '', message: '' };

            try {
                const data = await this.post(this.urls.save, {
                    category_id: this.categoryId,
                    page: this.page,
                    page_size: this.prefs.page_size,
                    ...this.diff(),
                });

                if (!data.success) {
                    this.message = data.message ?? t('Something went wrong.');
                    return;
                }

                // Re-render from what the database now holds, never from what
                // we hoped it would hold.
                await this.showRows(data.rows ?? {});
                this.reportStorefront(data);
            } catch {
                this.message = t('Something went wrong.');
            } finally {
                this.saving = false;
            }
        },

        async discard(): Promise<void> {
            if (this.dirty && !(await confirmDiscard())) return;

            await this.load(this.page);
            this.announce(t('Changes discarded.'));
        },

        /**
         * Whole-category operations.
         *
         * The distinction that matters is whether the operation **replaces** the
         * merchant's order or **preserves** it:
         *
         * - *Renumber*, and *Apply* with the Manual strategy, preserve it. They
         *   mean "make the order I am looking at the order". So any pending drag
         *   is committed first, and only then renumbered.
         * - A real strategy (bestsellers, and whatever else Pro adds) replaces
         *   it by definition, so it asks before throwing pending work away.
         *
         * The first version treated all of them as "replaces" and reloaded from
         * the database. Dragging a card and clicking Renumber therefore put the
         * card back where it started, which reads as the save being broken. It
         * was worse for Apply: Manual is the default selection, so the button
         * next to the grid discarded your arrangement and did nothing else.
         */
        async bulk(operation: string, strategy?: string): Promise<void> {
            const replacesOrder = operation === 'strategy' && strategy !== 'manual';

            if (replacesOrder) {
                const ok = await window.Nebula?.confirm?.({
                    title: t('Replace the order you arranged?'),
                    message: t('Applying an automatic order replaces the order you arranged.'),
                    confirmText: t('Replace order'),
                    danger: true,
                }) ?? false;
                if (!ok) return;
            } else if (this.dirty) {
                // Commit the drag, so Renumber renumbers what is on screen.
                await this.save();
                if (this.message) return;
            }

            this.saving = true;
            this.message = '';

            try {
                const data = await this.post(this.urls.bulk, {
                    category_id: this.categoryId,
                    operation,
                    strategy,
                });

                if (!data.success) {
                    this.message = data.message ?? t('Something went wrong.');
                    return;
                }

                await this.load(this.page);
                this.reportStorefront(data);
            } catch {
                this.message = t('Something went wrong.');
            } finally {
                this.saving = false;
            }
        },

        async load(page: number): Promise<void> {
            this.storefront = { state: '', message: '' };
            const url = new URL(this.urls.page, window.location.origin);
            url.searchParams.set('category_id', String(this.categoryId));
            url.searchParams.set('store', String(this.storeId));
            url.searchParams.set('page', String(page));
            url.searchParams.set('page_size', String(this.prefs.page_size));
            const query = this.query.trim();
            if (query !== '') url.searchParams.set('q', query);

            const response = await fetch(url.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = (await response.json()) as MerchandiserResponse;

            if (data.success) {
                this.appliedQuery = query;
                this.hydrate(data);
            } else {
                this.message = data.message ?? t('Something went wrong.');
            }
        },

        hydrate(payload: PagePayload): void {
            this.items = [...(payload.items ?? [])];
            this.total = payload.total ?? this.total;
            this.page = payload.page ?? this.page;
            this.snapshotBaseline();
            this.initSortable();
        },

        async goToPage(page: number): Promise<void> {
            if (page < 1 || page > this.totalPages || page === this.page) return;
            if (this.dirty && !(await confirmDiscard())) return;

            await this.load(page);
        },

        async savePreferences(changed: Partial<MerchandiserPreferences>): Promise<void> {
            Object.assign(this.prefs, changed);

            try {
                const data = await this.post(this.urls.preferences, changed);
                if (data.success && data.preferences) {
                    // The server clamps; take its answer rather than ours.
                    Object.assign(this.prefs, data.preferences);
                }
            } catch {
                // A preference that failed to store is not worth interrupting
                // the page for. It applies for this session either way.
            }

            if (changed.page_size !== undefined) {
                await this.load(1);
            }
        },

        /**
         * The form key goes in the **query string**, not the JSON body.
         *
         * Magento validates admin POSTs with
         * `Data\Form\FormKey\Validator::validate()`, which reads
         * `$request->getParam('form_key')`. `getParam` sees query and form-encoded
         * parameters; it cannot see a JSON body, so a form key posted as JSON is
         * a form key Magento never finds and every write is rejected before the
         * controller runs.
         *
         * This cost a whole E2E run to find: the endpoints answered correctly to
         * a PHP harness that called them directly, and silently to a browser.
         */
        async post(url: string, body: unknown): Promise<MerchandiserResponse> {
            const target = new URL(url, window.location.origin);
            target.searchParams.set('form_key', config.formKey);

            const response = await fetch(target.toString(), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(body),
            });

            return (await response.json()) as MerchandiserResponse;
        },

        // --- presentation ------------------------------------------------------------

        /**
         * Everything worth knowing about a card at a glance.
         *
         * A list rather than one badge, because the facts are independent: a
         * configurable can also be out of stock, and picking one to show means
         * hiding the other. And a plain configurable used to show *nothing*,
         * which reads as "no information" rather than as "this is a parent
         * product whose children carry the stock" — the single most confusing
         * card on the page.
         *
         * Simple products get no type chip: the type is only worth saying when
         * it changes what the row means.
         */
        badges(item: MerchandiserRow): { label: string; tone: string }[] {
            const out: { label: string; tone: string }[] = [];

            if (item.status === STATUS_DISABLED) {
                out.push({ label: t('Disabled'), tone: 'nebula-chip--error' });
            }
            if (item.visibility === VISIBILITY_NOT_INDIVIDUALLY) {
                out.push({ label: t('Not visible'), tone: 'nebula-chip--muted' });
            }
            if (!item.in_stock) {
                out.push({ label: t('Out of stock'), tone: 'nebula-chip--warning' });
            }

            const type = TYPE_LABELS[item.type_id ?? ''];
            if (type) {
                out.push({ label: t(type), tone: 'nebula-chip--info' });
            }

            for (const badge of item.badges ?? []) {
                out.push({ label: badge.label, tone: `nebula-chip--${badge.tone}` });
            }

            return out;
        },

        /**
         * Say the save landed, and — only when the server has something to add —
         * when a shopper will actually see it. Both go through the live region,
         * because "saved but not visible yet" is exactly the kind of thing a
         * screen-reader user would otherwise never learn.
         *
         * @param data the write endpoint's response
         */
        reportStorefront(data: MerchandiserResponse): void {
            const freshness = data.storefront;
            this.storefront = freshness?.message
                ? freshness
                : { state: '', message: '' };

            this.announce(
                this.storefront.message
                    ? t('Product order saved.') + ' ' + this.storefront.message
                    : t('Product order saved.'),
            );
        },

        /**
         * Leave for the category, asking first when there is unsaved work.
         *
         * The navigation happens here rather than through the link's own href:
         * a themed dialog resolves a promise, and an `href` cannot wait for one.
         * Reuses the same question Discard asks, because losing unsaved order is
         * the same loss whichever control causes it.
         *
         * @param url the category form to return to
         */
        async leaveFor(url: string): Promise<void> {
            if (this.dirty && !(await confirmDiscard())) return;

            window.location.assign(url);
        },

        announce(text: string): void {
            this.announcement = text;
        },

        // --- wiring ---------------------------------------------------------------------

        initSortable(): void {
            this.sortable?.destroy?.();
            this.sortable = null;

            const container = (this as unknown as { $refs?: Record<string, HTMLElement> }).$refs?.cards;
            if (!container || !window.Sortable) return;

            this.sortable = window.Sortable.create(container, {
                handle: '[data-merch-handle]',
                draggable: '[data-merch-id]',
                animation: 150,
                ghostClass: 'opacity-40',
                onEnd: (event: SortableDragEvent) => {
                    this.onDragEnd(event.oldIndex ?? -1, event.newIndex ?? -1);
                },
            });
        },

        /**
         * The unsaved-change guard. A merchandiser who has dragged twenty cards
         * and clicks the browser back button should be asked, once.
         */
        guardUnload(): void {
            window.addEventListener('beforeunload', (event: BeforeUnloadEvent) => {
                if (!this.dirty) return;
                event.preventDefault();
                event.returnValue = '';
            });
        },
    };
}

export function registerMerchandiser(): void {
    const install = (): void => {
        window.Alpine?.data('nebulaMerchandiser', (config: MerchandiserConfig) =>
            createMerchandiser(config));
    };

    if (window.Alpine) {
        install();
    } else {
        document.addEventListener('alpine:init', install);
    }
}
