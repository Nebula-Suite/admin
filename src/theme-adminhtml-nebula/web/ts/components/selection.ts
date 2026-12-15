/**
 * `nebulaSelection` Alpine component — entity-agnostic selection picker with
 * AJAX search. Generalized from `nebulaProductSelector`: the only entity-specific
 * assumption is `valueKey` (the row field that identifies an item, e.g. `id` for
 * products, `code` for coupons, `sku` for a SKU list). Columns and result layout
 * are rendered server-side by `snippet/selection.phtml`; this component owns only
 * the state (selected items, search) and the write-back value shapes.
 */

interface SelectionRow {
    [key: string]: unknown;
}

interface SelectionConfig {
    fieldName?: string;
    /** 'flat' (name[]=v), 'links' (name[i][id],[position]), or 'csv' (one joined input). */
    fieldFormat?: string;
    /** Row field that identifies an item. Default 'id'. */
    valueKey?: string;
    items?: SelectionRow[];
    searchUrl?: string;
    /** Extra query params sent with every search (e.g. { source: 'catalog_product' }). */
    searchParams?: Record<string, string>;
    formKey?: string;
    maxResults?: number;
    /** Single-select: picking a row replaces the selection and closes the picker. */
    single?: boolean;
    /** Show a per-item quantity input and default new rows to qty 1. */
    withQty?: boolean;
    /**
     * Search-only mode: the picker owns no selection.
     *
     * It keeps the modal, the debounced search, the result layout and Load more,
     * and gives up the staged table and the hidden inputs. Picking a row
     * dispatches `nebula-selection:pick` with `{ row }` and the host component
     * does whatever it means by "selected".
     *
     * This exists because the category merchandiser's selection *is* the
     * category's assignment set, ordered, written by a diff endpoint — a list
     * this picker must not own and must never serialise into the page. Without
     * this flag the only way to reuse the picker was to copy it, which is what
     * happened first and is what this replaces.
     */
    emitOnly?: boolean;
    /** Browse mode: the modal lists results and no row can be picked. */
    browseOnly?: boolean;
}

interface SearchPayload {
    items?: SelectionRow[];
    hasMore?: boolean;
    /**
     * A line the endpoint wants shown above its results, already translated.
     * The merchandiser uses it to say that an untyped picker is seeded from the
     * category's neighbourhood rather than from the whole catalogue; an endpoint
     * that sends nothing renders nothing.
     */
    notice?: string;
}

export function registerSelection(): void {
    const install = (): void => {
        window.Alpine?.data('nebulaSelection', (config: SelectionConfig = {}) => ({
            fieldName: config.fieldName ?? '',
            fieldFormat: config.fieldFormat ?? 'flat',
            valueKey: config.valueKey ?? 'id',
            items: (config.items ?? []).slice() as SelectionRow[],
            searchOpen: false,
            searchQuery: '',
            searchResults: [] as SelectionRow[],
            searching: false,
            notice: '',
            hasMore: false,
            searchUrl: config.searchUrl ?? '',
            searchParams: config.searchParams ?? {},
            formKey: config.formKey ?? '',
            maxResults: config.maxResults ?? 20,
            single: config.single ?? false,
            withQty: config.withQty ?? false,
            emitOnly: config.emitOnly ?? false,
            browseOnly: config.browseOnly ?? false,

            // NOTE: do not name this `valueOf` — that shadows Object.prototype.valueOf
            // and Alpine key expressions resolve it to the built-in, collapsing every
            // x-for :key to the same value so only one row renders.
            itemValue(row: SelectionRow): unknown {
                return row[this.valueKey];
            },

            /** The comma-joined value used by the `csv` field format. */
            get csvValue(): string {
                return this.items.map((r) => String(r[this.valueKey] ?? '')).join(',');
            },

            /** Open the picker fresh and browse the first page (no query yet). */
            openPicker(): void {
                this.searchQuery = '';
                this.searchResults = [];
                this.hasMore = false;
                this.notice = '';
                this.searchOpen = true;
                this.search();
            },

            /** New query/browse: replace the results. */
            search(): void {
                this.fetchPage(false);
            },

            /** Append the next page to the current results. */
            loadMore(): void {
                if (this.searching || !this.hasMore) {
                    return;
                }
                this.fetchPage(true);
            },

            fetchPage(append: boolean): void {
                // An empty query browses; typing filters server-side. Both hit the
                // endpoint so the modal always shows results, like the other pickers.
                this.searching = true;
                // Load more asks for the first page again without the rows already listed, rather than for the
                // next page: the endpoint reads one row past the limit to learn whether more exist, so its pages
                // do not line up with what was shown, and Magento answers a page past the end with its last page.
                const listed = append ? this.searchResults.map((r) => r[this.valueKey]) : [];
                const exclude = this.items.map((r) => r[this.valueKey]).concat(listed).join(',');
                const params = new URLSearchParams({
                    q: this.searchQuery,
                    exclude,
                    page: '1',
                    limit: String(this.maxResults),
                    form_key: this.formKey,
                    ...this.searchParams,
                });

                fetch(this.searchUrl + '?' + params.toString(), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                })
                    .then((resp) => resp.json() as Promise<SearchPayload>)
                    .then((data) => {
                        const rows = data.items ?? [];
                        const listedValues = new Set(listed);
                        this.searchResults = append
                            ? this.searchResults.concat(rows.filter((r) => !listedValues.has(r[this.valueKey])))
                            : rows;
                        // Only a fresh result set re-states what it is. Load more
                        // extends the set the notice already describes, and
                        // rewriting it there makes it flicker for no new fact.
                        if (!append) {
                            this.notice = data.notice ?? '';
                        }
                        this.hasMore = data.hasMore ?? false;
                        this.searching = false;
                    })
                    .catch(() => {
                        this.searching = false;
                    });
            },

            addItem(row: SelectionRow): void {
                if (this.browseOnly) {
                    return;
                }
                // Search-only: the host owns the selection. Hand the row over and
                // take the result off the list so it cannot be picked twice.
                // Deliberately before every other branch — this picker has no
                // `items`, so qty defaults and single-select do not apply.
                if (this.emitOnly) {
                    (this as unknown as { $dispatch: (n: string, d: unknown) => void })
                        .$dispatch('nebula-selection:pick', { row });
                    const picked = row[this.valueKey];
                    this.searchResults = this.searchResults.filter(
                        (r) => r[this.valueKey] !== picked,
                    );
                    return;
                }

                // Order-create and other qty-bearing pickers default a fresh row
                // to qty 1 so the hidden [qty] input and the number field have a
                // value immediately; consumers without withQty are unaffected.
                if (this.withQty && row.qty == null) {
                    row.qty = 1;
                }
                // Single-select: one item at a time — replace the selection and
                // close the picker so the choice is immediate (product_id, etc.).
                if (this.single) {
                    this.items = [row];
                    this.searchOpen = false;
                    return;
                }
                this.items.push(row);
                const v = row[this.valueKey];
                this.searchResults = this.searchResults.filter((r) => r[this.valueKey] !== v);
            },

            removeItem(index: number): void {
                this.items.splice(index, 1);
            },

            /**
             * Moves a selected row one place up or down. A `links` picker posts each row's index as its
             * position, so this is how a merchant sets the order.
             * @param index the row to move
             * @param step -1 for up, 1 for down
             */
            moveItem(index: number, step: -1 | 1): void {
                const target = index + step;
                if (target < 0 || target >= this.items.length) return;
                const [row] = this.items.splice(index, 1);
                if (row !== undefined) this.items.splice(target, 0, row);
            },
        }));
    };

    if (window.Alpine) {
        install();
    } else {
        document.addEventListener('alpine:init', install);
    }
}
