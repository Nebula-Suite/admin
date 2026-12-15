/**
 * `nebulaMerchandiserTab` — the read-only product list on the category form.
 *
 * ## Why this is not just a NebulaGrid
 *
 * The obvious answer to "give the tab paging and filters" is to render a real
 * grid definition, and it is the wrong one **here** for a concrete reason:
 * `NebulaGrid` does a full page reload on every filter, sort and page change,
 * and it reads unnamespaced request params (`page`, `pageSize`, `sort`,
 * `filters` — see `NebulaGrid\Block\Grid`). Inside the category *form* that
 * means every click on a pager navigates away from a form that may hold unsaved
 * edits, and its params collide with anything else on the page that wants a
 * `page`.
 *
 * So the tab pages over `fetch` against the merchandiser's own endpoint
 * instead: no navigation, no shared params, no risk to unsaved form state. The
 * grid's *look* is reused (`nebula-grid__*`); only its navigation model is not.
 *
 * ## It edits, and still renders no named input
 *
 * Adding and removing go straight to `nebula/merchandiser/save` over `fetch`,
 * as an explicit `{place}` / `{removed}` diff. Nothing about membership is
 * carried in the category form's POST, so `getPostedProducts()` still returns
 * null and `_saveCategoryProducts()` still returns before touching a row: the
 * mechanism that deleted 247 assignments on a rename stays impossible here,
 * because the field it needed is still absent. See
 * `decisions/merchandiser-writes-a-diff.md`.
 *
 * The consequence a merchant has to be told, and the tab says so next to the
 * count: **these writes land immediately.** They cannot wait for the category's
 * Save button, because waiting means carrying membership in the form POST,
 * which is the thing this refuses to do.
 *
 * Reordering stays on the merchandiser page. A tab that also dragged would be a
 * worse copy of it.
 */

import { t } from '../../i18n';
import type { MerchandiserRow } from './merchandiser';

export interface MerchandiserTabConfig {
    categoryId: number;
    storeId: number;
    pageUrl: string;
    /** `nebula/merchandiser/save`. Absent when the merchandiser is switched off. */
    saveUrl?: string;
    formKey?: string;
    /** False when the merchandiser is off, and then the tab only reads. */
    editable?: boolean;
    items: MerchandiserRow[];
    total: number;
    page: number;
    pageSize: number;
}

/** What the save endpoint says about when a shopper sees the change. */
interface StorefrontFreshness {
    state: string;
    message: string;
}

export function createMerchandiserTab(config: MerchandiserTabConfig) {
    return {
        categoryId: config.categoryId,
        storeId: config.storeId,
        pageUrl: config.pageUrl,

        items: [...(config.items ?? [])] as MerchandiserRow[],
        total: config.total ?? 0,
        page: config.page ?? 1,
        pageSize: config.pageSize ?? 24,
        query: '',

        saveUrl: config.saveUrl ?? '',
        formKey: config.formKey ?? '',
        editable: config.editable ?? false,

        loading: false,
        saving: false,
        message: '',
        announcement: '',
        storefront: { state: '', message: '' } as StorefrontFreshness,
        searchTimer: 0 as unknown as ReturnType<typeof setTimeout>,

        get totalPages(): number {
            return Math.max(1, Math.ceil(this.total / this.pageSize));
        },

        /** The rank shown against a row: its place in the whole category. */
        rank(index: number): number {
            return this.items[index]?.rank ?? (this.page - 1) * this.pageSize + index + 1;
        },

        onFilterInput(): void {
            clearTimeout(this.searchTimer);
            this.searchTimer = setTimeout(() => void this.load(1), 250);
        },

        async setPageSize(size: number): Promise<void> {
            this.pageSize = Math.max(1, size);
            await this.load(1);
        },

        async goToPage(page: number): Promise<void> {
            if (page < 1 || page > this.totalPages || page === this.page) return;
            await this.load(page);
        },

        async load(page: number): Promise<void> {
            this.loading = true;
            this.message = '';

            try {
                const url = new URL(this.pageUrl, window.location.origin);
                url.searchParams.set('category_id', String(this.categoryId));
                url.searchParams.set('store', String(this.storeId));
                url.searchParams.set('page', String(page));
                url.searchParams.set('page_size', String(this.pageSize));
                url.searchParams.set('q', this.query);

                const response = await fetch(url.toString(), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data = await response.json();

                if (!data.success) {
                    this.message = data.message ?? t('Something went wrong.');
                    return;
                }

                this.items = data.items ?? [];
                this.total = data.total ?? 0;
                this.page = data.page ?? page;
            } catch {
                this.message = t('Something went wrong.');
            } finally {
                this.loading = false;
            }
        },

        /**
         * The remove button's name. A row full of identical crosses tells a
         * screen reader nothing, so each one says which product it drops.
         *
         * @param item the row the button belongs to
         */
        removeTitle(item: MerchandiserRow): string {
            return t('Remove %1 from this category', item.name);
        },

        /**
         * Take a product out of the category, now.
         *
         * Confirmed first, through the themed dialog rather than the browser's:
         * this is the one control on the tab that destroys something, it acts
         * immediately, and the category's Cancel button cannot undo it. A raw
         * `window.confirm` next to a themed modal is a defect this estate has
         * already fixed once — see `components/record-manager.ts`.
         *
         * @param item the row being removed
         */
        async removeProduct(item: MerchandiserRow): Promise<void> {
            if (!this.editable || this.saving) return;

            const ok = await window.Nebula?.confirm?.({
                title: t('Remove from category'),
                message: t(
                    '%1 will be taken out of this category straight away. '
                    + 'The category\'s Cancel button will not put it back.',
                    item.name,
                ),
                confirmText: t('Remove'),
                danger: true,
            }) ?? false;
            if (!ok) return;

            await this.write({ removed: [item.id] }, t('%1 removed from the category.', item.name));
        },

        /**
         * Add the product the picker handed over.
         *
         * Sent as `place` rather than as a position: the tab shows one filtered
         * page and does not know where the category's top or bottom actually is.
         * The server reads that inside the transaction it writes in.
         *
         * @param row the picked product
         */
        async addProduct(row: MerchandiserRow): Promise<void> {
            if (!this.editable || this.saving) return;

            await this.write({ place: [row.id] }, t('%1 added to the category.', row.name));
        },

        /**
         * Post a diff, then re-read the page from the database rather than
         * patching the list in place — a write that silently did not land shows
         * up immediately instead of on the next visit.
         *
         * @param diff  the merchandising diff to apply
         * @param spoken what to announce when it worked
         */
        async write(diff: Record<string, number[]>, spoken: string): Promise<void> {
            this.saving = true;
            this.message = '';
            this.storefront = { state: '', message: '' };

            try {
                // The form key rides in the query string, not the body: the
                // body is JSON and Magento's FormKeyValidator reads request
                // params. Same shape the merchandiser page posts in.
                const target = new URL(this.saveUrl, window.location.origin);
                target.searchParams.set('form_key', this.formKey);

                const response = await fetch(target.toString(), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        category_id: this.categoryId,
                        store: this.storeId,
                        page: this.page,
                        page_size: this.pageSize,
                        ...diff,
                    }),
                });
                const data = await response.json();

                if (!data.success) {
                    this.message = data.message ?? t('Something went wrong.');
                    return;
                }

                if (data.storefront?.message) {
                    this.storefront = data.storefront;
                }
                this.announcement = spoken;
                await this.load(this.page);
            } catch {
                this.message = t('Something went wrong.');
            } finally {
                this.saving = false;
            }
        },

        badge(item: MerchandiserRow): { label: string; tone: string } | null {
            if (item.status === 2) {
                return { label: t('Disabled'), tone: 'nebula-chip--error' };
            }
            if (item.visibility === 1) {
                return { label: t('Not visible'), tone: 'nebula-chip--muted' };
            }
            if (!item.in_stock) {
                return { label: t('Out of stock'), tone: 'nebula-chip--warning' };
            }

            return null;
        },
    };
}

export function registerMerchandiserTab(): void {
    const install = (): void => {
        window.Alpine?.data('nebulaMerchandiserTab', (config: MerchandiserTabConfig) =>
            createMerchandiserTab(config));
    };

    if (window.Alpine) {
        install();
    } else {
        document.addEventListener('alpine:init', install);
    }
}
