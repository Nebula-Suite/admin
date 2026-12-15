/**
 * nebulaBundleOptions — the bundle builder: options as cards, their products as rows that can be ordered and moved
 * between options, a product drawer limited to what core accepts in a bundle, and a live price range and problem list.
 *
 * It posts core's `bundle_options[bundle_options]` contract. Positions are renumbered from the on-screen order on
 * every save, so order is what the merchant sees.
 */

import type { SortableEvent } from 'sortablejs';
import type { NebulaModelStore } from '../models';
import type { SerializedPair } from '../types';
import { errorsFirst, fill, followForm, readFormValues, type Problem } from '../components/catalog/summary-rail';

export type { Problem };

export type OptionType = 'select' | 'radio' | 'checkbox' | 'multi';

/** How the storefront renders an option's products; auto follows the option type. */
export type OptionView = 'auto' | 'cards' | 'rows' | 'chips';

export interface BundleSelection {
    selection_id?: string | number;
    product_id: string | number;
    name?: string;
    sku?: string;
    /** The selection's own price value, used only by fixed-price bundles. */
    price: number | string;
    /** 0 fixed amount, 1 percent of the bundle's price. */
    price_type?: number | string;
    qty: number | string;
    is_default: boolean;
    can_change_qty: boolean;
    thumbnail?: string;
    catalog_price?: number;
    stock_qty?: number;
    in_stock?: boolean;
    enabled?: boolean;
    delete?: string;
    _key?: string;
}

export interface BundleOption {
    option_id?: string | number;
    title: string;
    type: OptionType;
    required: boolean;
    /** This scope's own description; a store view with none shows `default_description`. */
    description?: string;
    default_description?: string;
    /** Media-relative path as stored, or the picker's absolute URL once changed; the server stores it relative. */
    image?: string;
    image_url?: string;
    view?: OptionView;
    selections: BundleSelection[];
    delete?: string;
    _key?: string;
}

interface FoundProduct {
    id: string | number;
    name: string;
    sku: string;
    price?: number | null;
    thumbnail?: string;
    type_id?: string;
}

export interface BundleOptionsConfig {
    existingOptions?: BundleOption[];
    searchUrl: string;
    formKey: string;
    currency?: string;
    dynamicPrice?: boolean;
    /** True when the storefront renders per option views, so the view is shown and posted. */
    optionViews?: boolean;
    /** Translated problem messages keyed as in `problems`, with %1, %2 placeholders. */
    labels?: Partial<typeof DEFAULT_LABELS>;
}

const SINGLE: OptionType[] = ['select', 'radio'];

const DEFAULT_LABELS = {
    optionName: 'Option %1',
    noTitle: '%1 has no title.',
    noProducts: '%1 has no products, so it will not be saved.',
    manyDefaults: '%1 allows one choice but has %2 defaults.',
    noDefault: '%1 is required but has no default.',
    disabled: '%1 in %2 is disabled.',
    outOfStock: '%1 in %2 is out of stock.',
    overDiscount: '%1 in %2 has a discount over 100%.',
    noQty: '%1 in %2 has no quantity.',
};

let keySeq = 0;
const nextKey = (): string => 'k' + String(++keySeq);

/**
 * @param type an option's input type
 * @returns true when the shopper picks exactly one product in it
 */
export const isSingle = (type: string): boolean => SINGLE.includes(type as OptionType);

export function createBundleOptions(config: BundleOptionsConfig) {
    const options: BundleOption[] = (config.existingOptions ?? []).map((o) => ({
        description: '',
        image: '',
        image_url: '',
        view: 'auto' as OptionView,
        ...o,
        _key: nextKey(),
        delete: '',
        selections: o.selections.map((s) => ({ ...s, _key: nextKey(), delete: '' })),
    }));

    return {
        options,
        searchUrl: config.searchUrl,
        formKey: config.formKey,
        currency: config.currency ?? '',
        dynamicPrice: config.dynamicPrice ?? true,
        optionViews: config.optionViews ?? false,
        labels: { ...DEFAULT_LABELS, ...(config.labels ?? {}) },
        basePrice: 0,
        _sortables: new Map<string, { destroy(): void }>(),
        optionTypes: [
            { value: 'radio', label: 'Radio' },
            { value: 'select', label: 'Drop-down' },
            { value: 'checkbox', label: 'Checkbox' },
            { value: 'multi', label: 'Multi select' },
        ] as Array<{ value: OptionType; label: string }>,

        drawer: {
            open: false,
            optionKey: '',
            query: '',
            results: [] as FoundProduct[],
            picked: [] as FoundProduct[],
            page: 1,
            hasMore: false,
            loading: false,
        },

        init(this: any): void {
            const models = window.Alpine.store('nebulaModels') as NebulaModelStore | undefined;
            if (models) models.register('section:bundleOptions', this);
            this.readPriceFields();
            followForm(this.$el as HTMLElement | undefined, () => this.readPriceFields());
        },

        destroy(): void {
            const models = window.Alpine.store('nebulaModels') as NebulaModelStore | undefined;
            if (models) models.unregister('section:bundleOptions');
            (this as any)._sortables.forEach((s: { destroy(): void }) => s.destroy());
            (this as any)._sortables.clear();
        },

        /**
         * Reads the bundle's price type and base price from their field models. A disabled field (price type after
         * the first save) serializes nothing, so the value the page was rendered with stands.
         */
        readPriceFields(this: any): void {
            const values = readFormValues(this, ['product[price_type]', 'product[price]']);
            const priceType = values['product[price_type]'];
            const price = values['product[price]'];
            if (priceType !== undefined) this.dynamicPrice = priceType === '0';
            if (price !== undefined) this.basePrice = parseFloat(price) || 0;
        },

        get visibleOptions(): BundleOption[] {
            return (this as any).options.filter((o: BundleOption) => o.delete !== '1');
        },

        /**
         * @param option a bundle option
         * @returns its selections that are not marked for deletion
         */
        visibleSelections(option: BundleOption): BundleSelection[] {
            return option.selections.filter((s) => s.delete !== '1');
        },

        addOption(this: any): void {
            this.options.push({
                option_id: '',
                title: '',
                type: 'radio',
                required: true,
                description: '',
                image: '',
                image_url: '',
                view: 'auto',
                selections: [],
                delete: '',
                _key: nextKey(),
            });
        },

        removeOption(this: any, option: BundleOption): void {
            if (option.option_id) {
                option.delete = '1';
            } else {
                this.options.splice(this.options.indexOf(option), 1);
            }
        },

        moveOption(this: any, option: BundleOption, step: -1 | 1): void {
            const visible: BundleOption[] = this.visibleOptions;
            const target = visible[visible.indexOf(option) + step];
            if (!target) return;
            const from = this.options.indexOf(option);
            const to = this.options.indexOf(target);
            this.options.splice(from, 1);
            this.options.splice(to, 0, option);
        },

        /**
         * Changes an option's input type. Going from many choices to one keeps only the first default, as a single
         * choice cannot have two.
         */
        setType(this: any, option: BundleOption, type: OptionType): void {
            option.type = type;
            if (isSingle(type)) {
                let seen = false;
                this.visibleSelections(option).forEach((s: BundleSelection) => {
                    if (s.is_default && seen) s.is_default = false;
                    if (s.is_default) seen = true;
                });
            }
        },

        toggleDefault(this: any, option: BundleOption, selection: BundleSelection): void {
            if (isSingle(option.type)) {
                const wasDefault = selection.is_default;
                this.visibleSelections(option).forEach((s: BundleSelection) => (s.is_default = false));
                selection.is_default = !wasDefault;
            } else {
                selection.is_default = !selection.is_default;
            }
        },

        removeSelection(option: BundleOption, selection: BundleSelection): void {
            if (selection.selection_id) {
                selection.delete = '1';
            } else {
                option.selections.splice(option.selections.indexOf(selection), 1);
            }
        },

        moveSelection(this: any, option: BundleOption, selection: BundleSelection, step: -1 | 1): void {
            const visible: BundleSelection[] = this.visibleSelections(option);
            const target = visible[visible.indexOf(selection) + step];
            if (!target) return;
            option.selections.splice(option.selections.indexOf(selection), 1);
            option.selections.splice(option.selections.indexOf(target) + (step === 1 ? 1 : 0), 0, selection);
        },

        /**
         * Moves a product to another option. Core ties a selection to its option, so this is a removal here and a new
         * selection there: the product keeps its settings but gets a new selection id on save.
         */
        moveSelectionTo(this: any, from: BundleOption, selection: BundleSelection, targetKey: string): void {
            const to: BundleOption | undefined = this.options.find((o: BundleOption) => o._key === targetKey);
            if (!to || to === from) return;
            if (this.visibleSelections(to).some((s: BundleSelection) => String(s.product_id) === String(selection.product_id))) {
                return;
            }
            const copy: BundleSelection = { ...selection, selection_id: '', delete: '', _key: nextKey() };
            if (isSingle(to.type) && copy.is_default) {
                copy.is_default = !this.visibleSelections(to).some((s: BundleSelection) => s.is_default);
            }
            this.removeSelection(from, selection);
            to.selections.push(copy);
        },

        /**
         * Replays an option drag on the array. Indices count visible options only, as the DOM does.
         * @param from the dragged option's visible index
         * @param to where it was dropped, as a visible index
         */
        dropOption(this: any, from: number, to: number): void {
            const visible: BundleOption[] = this.visibleOptions;
            const moved = visible[from];
            const target = visible[to];
            if (!moved || !target || from === to) return;
            this.options.splice(this.options.indexOf(moved), 1);
            const at = this.options.indexOf(target);
            this.options.splice(from < to ? at + 1 : at, 0, moved);
        },

        /**
         * Replays a product drag on the array. Across options it is the "Move to" move, placed where it was dropped.
         * @param fromKey the source option's key
         * @param fromIndex the product's visible index in it
         * @param toKey the target option's key
         * @param toIndex the drop position, as a visible index in the target
         * @returns false when the target already holds the product, so nothing moved
         */
        dropSelection(this: any, fromKey: string, fromIndex: number, toKey: string, toIndex: number): boolean {
            const from: BundleOption | undefined = this.options.find((o: BundleOption) => o._key === fromKey);
            const to: BundleOption | undefined = this.options.find((o: BundleOption) => o._key === toKey);
            const selection: BundleSelection | undefined = from ? this.visibleSelections(from)[fromIndex] : undefined;
            if (!from || !to || !selection) return false;

            const rows: BundleSelection[] = this.visibleSelections(to);
            if (from === to) {
                const target = rows[toIndex];
                if (!target || fromIndex === toIndex) return true;
                from.selections.splice(from.selections.indexOf(selection), 1);
                const at = from.selections.indexOf(target);
                from.selections.splice(fromIndex < toIndex ? at + 1 : at, 0, selection);
                return true;
            }

            if (this.holdsProduct(to, selection.product_id)) return false;
            const before = rows[toIndex];
            this.moveSelectionTo(from, selection, toKey);
            if (before) {
                const copy = to.selections.pop() as BundleSelection;
                to.selections.splice(to.selections.indexOf(before), 0, copy);
            }
            return true;
        },

        /**
         * @param option a bundle option
         * @param productId a product id
         * @returns true when the option already offers that product
         */
        holdsProduct(this: any, option: BundleOption, productId: string | number): boolean {
            return this.visibleSelections(option).some((s: BundleSelection) => String(s.product_id) === String(productId));
        },

        /** Makes the option cards draggable by their handle. Called from the list's `x-init`. */
        bindOptionDrag(this: any, list: HTMLElement): void {
            this.bindSortable('options', list, {
                handle: '[data-option-handle]',
                onEnd: (evt: SortableEvent) => this.dropOption(evt.oldDraggableIndex ?? 0, evt.newDraggableIndex ?? 0),
            });
        },

        /**
         * Makes one option's product rows draggable, within it and onto other options. A drop on an option that
         * already holds the product is refused while dragging, so nothing lands there.
         * @param list the option's row list
         * @param optionKey the option's key
         */
        bindRowDrag(this: any, list: HTMLElement, optionKey: string): void {
            list.dataset['optionKey'] = optionKey;
            this.bindSortable('rows:' + optionKey, list, {
                handle: '[data-row-handle]',
                group: 'nebula-bundle-rows',
                onMove: (evt: { from: HTMLElement; to: HTMLElement; dragged: HTMLElement }) => {
                    if (evt.to === evt.from) return true;
                    const to = this.options.find((o: BundleOption) => o._key === evt.to.dataset['optionKey']);
                    return !(to && this.holdsProduct(to, evt.dragged.dataset['productId'] ?? ''));
                },
                onEnd: (evt: SortableEvent) => this.dropSelection(
                    evt.from.dataset['optionKey'] ?? '',
                    evt.oldDraggableIndex ?? 0,
                    evt.to.dataset['optionKey'] ?? '',
                    evt.newDraggableIndex ?? 0,
                ),
            });
        },

        /**
         * Sortable moves nodes that Alpine's `x-for` owns, so each drop is put back where it came from and replayed
         * on the array, which then renders the new order.
         * @param id one instance per list; binding again replaces it
         * @param list the element whose children are dragged
         * @param options Sortable options; `onEnd` receives the event after the DOM is restored
         */
        bindSortable(this: any, id: string, list: HTMLElement, options: Record<string, any>): void {
            const Sortable = window.Sortable;
            if (!Sortable) return;
            this._sortables.get(id)?.destroy();
            let home: Node | null = null;
            let from: HTMLElement | null = null;
            this._sortables.set(id, Sortable.create(list, {
                ...options,
                draggable: '[data-sort-row]',
                animation: 150,
                ghostClass: 'opacity-40',
                onStart: (evt: SortableEvent) => {
                    home = evt.item.nextSibling;
                    from = evt.from;
                },
                onEnd: (evt: SortableEvent) => {
                    from?.insertBefore(evt.item, home);
                    options['onEnd'](evt);
                },
            }));
        },

        /**
         * Picks the option's picture in the media library. Cancelling keeps the current one.
         * @param option a bundle option
         */
        async pickImage(option: BundleOption): Promise<void> {
            const picked = await window.NebulaMedia?.open({ resetSelection: true });
            if (!picked?.src) return;
            option.image = picked.src;
            option.image_url = picked.src;
        },

        /** @param option a bundle option */
        clearImage(option: BundleOption): void {
            option.image = '';
            option.image_url = '';
        },

        /**
         * @param selection a bundle product row
         * @returns what one unit of it adds to the bundle price in the current price mode
         */
        unitPrice(this: any, selection: BundleSelection): number {
            if (this.dynamicPrice) return Number(selection.catalog_price ?? 0);
            const value = Number(selection.price) || 0;
            return Number(selection.price_type) === 1 ? (this.basePrice * value) / 100 : value;
        },

        /**
         * @returns the lowest and highest bundle price the options allow, at each product's default quantity
         */
        get priceRange(): { min: number; max: number } {
            const self = this as any;
            let min = self.dynamicPrice ? 0 : self.basePrice;
            let max = min;
            self.visibleOptions.forEach((option: BundleOption) => {
                const lines: number[] = self
                    .visibleSelections(option)
                    .map((s: BundleSelection) => self.unitPrice(s) * (Number(s.qty) || 0));
                if (lines.length === 0) return;
                if (option.required) min += Math.min(...lines);
                max += isSingle(option.type) ? Math.max(...lines) : lines.reduce((a, b) => a + b, 0);
            });
            return { min, max };
        },

        /** @returns what would go wrong on the storefront or be dropped by core, most serious first */
        get problems(): Problem[] {
            const self = this as any;
            const l: typeof DEFAULT_LABELS = self.labels;
            const found: Problem[] = [];
            self.visibleOptions.forEach((option: BundleOption, i: number) => {
                const name = option.title.trim() || fill(l.optionName, i + 1);
                const rows: BundleSelection[] = self.visibleSelections(option);
                if (option.title.trim() === '') found.push({ level: 'error', text: fill(l.noTitle, name) });
                if (rows.length === 0) found.push({ level: 'error', text: fill(l.noProducts, name) });
                const defaults = rows.filter((s) => s.is_default).length;
                if (isSingle(option.type) && defaults > 1) {
                    found.push({ level: 'error', text: fill(l.manyDefaults, name, defaults) });
                }
                if (option.required && rows.length > 0 && defaults === 0) {
                    found.push({ level: 'warning', text: fill(l.noDefault, name) });
                }
                rows.forEach((s) => {
                    const product = s.name ?? s.sku ?? '';
                    if (s.enabled === false) found.push({ level: 'warning', text: fill(l.disabled, product, name) });
                    else if (s.in_stock === false) found.push({ level: 'warning', text: fill(l.outOfStock, product, name) });
                    if (!self.dynamicPrice && Number(s.price_type) === 1 && Number(s.price) > 100) {
                        found.push({ level: 'error', text: fill(l.overDiscount, product, name) });
                    }
                    if (!(Number(s.qty) > 0)) found.push({ level: 'error', text: fill(l.noQty, product, name) });
                });
            });
            return errorsFirst(found);
        },

        /**
         * @param amount a price in the base currency
         * @returns the amount with the store's currency symbol
         */
        money(this: any, amount: number): string {
            return this.currency + amount.toFixed(2);
        },

        openDrawer(this: any, option: BundleOption): void {
            this.drawer.open = true;
            this.drawer.optionKey = option._key;
            this.drawer.query = '';
            this.drawer.picked = [];
            this.search(false);
        },

        get drawerOption(): BundleOption | undefined {
            const self = this as any;
            return self.options.find((o: BundleOption) => o._key === self.drawer.optionKey);
        },

        /** @param more true to append the next page to the results rather than replace them */
        search(this: any, more: boolean): void {
            const option: BundleOption | undefined = this.drawerOption;
            const exclude = option ? this.visibleSelections(option).map((s: BundleSelection) => String(s.product_id)) : [];
            this.drawer.page = more ? this.drawer.page + 1 : 1;
            this.drawer.loading = true;
            const params = new URLSearchParams({
                source: 'catalog_product_bundle_child',
                q: this.drawer.query,
                page: String(this.drawer.page),
                limit: '24',
                exclude: exclude.join(','),
                form_key: this.formKey,
            });
            fetch(this.searchUrl + '?' + params.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            })
                .then((r) => r.json())
                .then((data: { items?: FoundProduct[]; hasMore?: boolean }) => {
                    const items = data.items ?? [];
                    this.drawer.results = more ? this.drawer.results.concat(items) : items;
                    this.drawer.hasMore = Boolean(data.hasMore);
                })
                .finally(() => {
                    this.drawer.loading = false;
                });
        },

        isPicked(this: any, product: FoundProduct): boolean {
            return this.drawer.picked.some((p: FoundProduct) => p.id === product.id);
        },

        togglePick(this: any, product: FoundProduct): void {
            const at = this.drawer.picked.findIndex((p: FoundProduct) => p.id === product.id);
            if (at >= 0) this.drawer.picked.splice(at, 1);
            else this.drawer.picked.push(product);
        },

        /** Adds the picked products to the drawer's option. New products start at price 0 and quantity 1. */
        addPicked(this: any): void {
            const option: BundleOption | undefined = this.drawerOption;
            if (!option) return;
            const hasDefault = this.visibleSelections(option).some((s: BundleSelection) => s.is_default);
            this.drawer.picked.forEach((p: FoundProduct, i: number) => {
                option.selections.push({
                    selection_id: '',
                    product_id: p.id,
                    name: p.name,
                    sku: p.sku,
                    price: 0,
                    price_type: 0,
                    qty: 1,
                    is_default: !hasDefault && i === 0,
                    can_change_qty: false,
                    thumbnail: p.thumbnail ?? '',
                    catalog_price: Number(p.price ?? 0),
                    delete: '',
                    _key: nextKey(),
                });
            });
            this.drawer.open = false;
        },

        /**
         * Refuses the save while any problem is an error, and brings the problem list into view. Warnings do not block.
         * @returns true when the bundle can be saved
         */
        validate(this: any): boolean {
            if (!this.problems.some((p: Problem) => p.level === 'error')) return true;
            (this.$el as HTMLElement | undefined)
                ?.querySelector('.nebula-bundle-problems')
                ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return false;
        },

        serialize(this: any): SerializedPair[] {
            const pairs: SerializedPair[] = [];
            pairs.push({ name: 'affect_bundle_product_selections', value: '1' });
            // Tells the save guard this section rendered, so an emptied bundle is saved as empty.
            pairs.push({ name: 'nebula_sections[]', value: 'bundle' });

            let position = 0;
            this.options.forEach((option: BundleOption, oi: number) => {
                const prefix = 'bundle_options[bundle_options][' + String(oi) + ']';
                pairs.push({ name: prefix + '[title]', value: option.title });
                pairs.push({ name: prefix + '[type]', value: option.type });
                pairs.push({ name: prefix + '[required]', value: option.required ? '1' : '0' });
                pairs.push({ name: prefix + '[position]', value: option.delete === '1' ? 0 : ++position });
                pairs.push({ name: prefix + '[option_id]', value: option.option_id ?? '' });
                pairs.push({ name: prefix + '[delete]', value: option.delete ?? '' });
                pairs.push({ name: prefix + '[nebula_description]', value: option.description ?? '' });
                pairs.push({ name: prefix + '[nebula_image]', value: option.image ?? '' });
                // Without the views module the field is hidden; not posting it leaves a stored view alone.
                if (this.optionViews) {
                    pairs.push({ name: prefix + '[nebula_view]', value: option.view ?? 'auto' });
                }

                let selPosition = 0;
                option.selections.forEach((sel, si) => {
                    const sp = prefix + '[bundle_selections][' + String(si) + ']';
                    pairs.push({ name: sp + '[product_id]', value: sel.product_id });
                    pairs.push({ name: sp + '[selection_qty]', value: sel.qty });
                    pairs.push({ name: sp + '[selection_price_value]', value: sel.price });
                    pairs.push({ name: sp + '[selection_price_type]', value: sel.price_type ?? 0 });
                    pairs.push({ name: sp + '[is_default]', value: sel.is_default ? '1' : '0' });
                    pairs.push({
                        name: sp + '[selection_can_change_qty]',
                        // Core ignores it for checkbox and multi options; post 0 so the stored value says so too.
                        value: sel.can_change_qty && isSingle(option.type) ? '1' : '0',
                    });
                    pairs.push({ name: sp + '[position]', value: sel.delete === '1' ? 0 : ++selPosition });
                    pairs.push({ name: sp + '[selection_id]', value: sel.selection_id ?? '' });
                    pairs.push({ name: sp + '[delete]', value: sel.delete ?? '' });
                });
            });

            return pairs;
        },
    };
}

function register(): void {
    window.Alpine.data('nebulaBundleOptions', (config: BundleOptionsConfig) => createBundleOptions(config));
}

if (window.Alpine) {
    register();
} else {
    document.addEventListener('alpine:init', register);
}
