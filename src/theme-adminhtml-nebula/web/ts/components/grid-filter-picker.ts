/**
 * `nebulaGridFilterPicker` Alpine component — the search half of a
 * `filter: "picker"` grid column.
 *
 * A select filter renders every option into the page. That is right for a
 * status column with four values and wrong for anything whose option set grows
 * with the merchant's data: a catalogue with two thousand categories shipped
 * two thousand `<option>`s on every product grid render, filtered or not. This
 * asks `nebula/selection/search` for a page of matches instead.
 *
 * It deliberately owns the search and nothing else. Writing the filter and
 * applying it happen in template expressions, where the grid's own Alpine scope
 * (`pendingFilters`, `applyAllFilters()`) is in reach — a nested component's
 * `this` is its own data, not the parent's, so a `pick()` method here would
 * have to reach for the parent by other means and would be the wrong seam.
 */

import { t } from '../i18n';

interface PickerRow {
    id: string | number;
    label: string;
}

interface PickerConfig {
    searchUrl?: string;
    source?: string;
    pageSize?: number;
}

interface PickerResponse {
    items?: unknown;
    hasMore?: unknown;
}

/** Rows the endpoint returns per page. The server caps at 100 regardless. */
const DEFAULT_PAGE_SIZE = 20;

/**
 * Narrow one endpoint row to what the list renders. A source may return any
 * shape; `label` is the picker contract, with `name` and `title` accepted so a
 * source written for another purpose needs no wrapper.
 *
 * @param {unknown} raw One row from the search endpoint.
 * @returns {PickerRow | null} The row, or null when it carries no usable id.
 */
function toRow(raw: unknown): PickerRow | null {
    if (typeof raw !== 'object' || raw === null) return null;

    const row = raw as Record<string, unknown>;
    const id = row.id ?? row.value;
    if (typeof id !== 'string' && typeof id !== 'number') return null;

    const label = [row.label, row.name, row.title].find((v) => typeof v === 'string' && v !== '');

    return { id, label: typeof label === 'string' ? label : String(id) };
}

export function registerGridFilterPicker(): void {
    const install = (): void => {
        window.Alpine?.data('nebulaGridFilterPicker', (config: PickerConfig = {}) => ({
            searchUrl: config.searchUrl ?? '',
            source: config.source ?? '',
            pageSize: config.pageSize ?? DEFAULT_PAGE_SIZE,

            term: '',
            rows: [] as PickerRow[],
            page: 1,
            hasMore: false,
            loading: false,
            loaded: false,
            error: '',

            /**
             * The first browse, deferred until the popover opens. The filter row
             * is in the DOM on every grid render, so searching on init would put
             * one request per pickable column on every page load, for a control
             * nobody has touched.
             *
             * @returns {void}
             */
            ensureLoaded(this: PickerState): void {
                if (this.loaded || this.loading) return;
                void this.run(true);
            },

            /**
             * Re-run from the first page. Bound to the input, debounced there.
             *
             * @returns {void}
             */
            search(this: PickerState): void {
                void this.run(true);
            },

            /**
             * Append the next page of matches.
             *
             * @returns {void}
             */
            loadMore(this: PickerState): void {
                if (this.loading || !this.hasMore) return;
                this.page += 1;
                void this.run(false);
            },

            /**
             * Fetch one page and either replace or append.
             *
             * A slow first request must not overwrite a later, narrower one, so
             * each run takes a token and a stale response is dropped on return.
             *
             * @param {boolean} reset Start from page one and replace the rows.
             * @returns {Promise<void>}
             */
            async run(this: PickerState, reset: boolean): Promise<void> {
                if (this.searchUrl === '' || this.source === '') {
                    this.error = t('Search is unavailable.');
                    return;
                }

                if (reset) this.page = 1;

                const token = ++this.token;
                this.loading = true;
                this.error = '';

                try {
                    const url = new URL(this.searchUrl, window.location.origin);
                    url.searchParams.set('source', this.source);
                    url.searchParams.set('q', this.term);
                    url.searchParams.set('page', String(this.page));
                    url.searchParams.set('limit', String(this.pageSize));

                    const response = await fetch(url.toString(), {
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json' },
                    });
                    if (!response.ok) throw new Error(String(response.status));

                    const payload = (await response.json()) as PickerResponse;
                    if (token !== this.token) return;

                    const rows = Array.isArray(payload.items)
                        ? payload.items.map(toRow).filter((r): r is PickerRow => r !== null)
                        : [];

                    this.rows = reset ? rows : [...this.rows, ...rows];
                    this.hasMore = payload.hasMore === true;
                    this.loaded = true;
                } catch {
                    if (token !== this.token) return;
                    // An unreachable or refused search says so. An empty list
                    // would read as "no such category", which is a different
                    // and wrong answer — and the ACL refusal that produces it
                    // is exactly the case worth seeing.
                    this.error = t('Search is unavailable.');
                    this.rows = [];
                    this.hasMore = false;
                } finally {
                    if (token === this.token) this.loading = false;
                }
            },

            token: 0,
        }));
    };

    if (window.Alpine) {
        install();
    } else {
        document.addEventListener('alpine:init', install);
    }
}

/** Shape of the component's own data, for `this` inside its methods. */
interface PickerState {
    searchUrl: string;
    source: string;
    pageSize: number;
    term: string;
    rows: PickerRow[];
    page: number;
    hasMore: boolean;
    loading: boolean;
    loaded: boolean;
    error: string;
    token: number;
    ensureLoaded(): void;
    search(): void;
    loadMore(): void;
    run(reset: boolean): Promise<void>;
}
