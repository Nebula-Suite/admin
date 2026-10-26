/**
 * `nebulaProductSources` Alpine component: the product's stock per source on a shop with more than one source,
 * with core's assign and unassign.
 *
 * Core does this with a dynamic-rows grid and an "Assign Sources" modal listing every source. As on the stock
 * form (`stock-sources.ts`), a searchable list under the rows does the same job for what is, in practice, a
 * short list. The rows post as `sources[assigned_sources][i][...]` through a model on submit, with the `sources`
 * section marker, so the markup carries no names and no hidden inputs (owner rule). Removing every row posts the
 * marker alone, which core reads as "no sources" and unassigns them all.
 */

import type { NebulaModelStore } from '../../models';
import type { SerializedPair } from '../../types';

const MODEL_KEY = 'section:sources';

export interface ProductSourceRow {
    source_code: string;
    name: string;
    quantity: string | number;
    status: string | number;
    notify_stock_qty: string | number | null;
    /** Whether the low-stock threshold follows the configuration default. */
    notify_use_default: boolean;
}

export interface ProductSourcesConfig {
    assigned?: ProductSourceRow[];
    selectable?: { code: string; name: string }[];
    /** The configured low-stock threshold a newly assigned source starts with. */
    notifyDefault?: string | number | null;
}

export interface ProductSourcesState {
    $el?: HTMLElement;
    assigned: ProductSourceRow[];
    selectable: { code: string; name: string }[];
    notifyDefault: string | number | null;
    search: string;
    readonly available: { code: string; name: string }[];
    assign(code: string): void;
    unassign(index: number): void;
    init(): void;
    destroy(): void;
}

/**
 * What the panel posts: the section marker, then each row as core's Sources panel posts it.
 *
 * @param rows The assigned sources in display order.
 * @returns The request pairs.
 */
export function serializeSources(rows: ProductSourceRow[]): SerializedPair[] {
    const pairs: SerializedPair[] = [{ name: 'nebula_sections[]', value: 'sources' }];
    rows.forEach((row, i) => {
        const key = `sources[assigned_sources][${i}]`;
        pairs.push(
            { name: `${key}[source_code]`, value: row.source_code },
            { name: `${key}[quantity]`, value: String(row.quantity ?? '') },
            { name: `${key}[status]`, value: String(row.status) },
            { name: `${key}[notify_stock_qty]`, value: row.notify_stock_qty === null ? '' : String(row.notify_stock_qty) },
            { name: `${key}[notify_stock_qty_use_default]`, value: row.notify_use_default ? '1' : '0' },
        );
    });

    return pairs;
}

/**
 * The panel's state and behaviour.
 *
 * @param config The assigned rows, every selectable source and the default low-stock threshold.
 * @returns The Alpine component object.
 */
export function createProductSources(config: ProductSourcesConfig = {}): ProductSourcesState {
    // Read and write through `this` only: a getter closing over the returned object registers no Alpine
    // dependency and the list stops updating.
    return {
        assigned: config.assigned ?? [],
        selectable: config.selectable ?? [],
        notifyDefault: config.notifyDefault ?? null,
        search: '',

        get available(): { code: string; name: string }[] {
            const taken = new Set(this.assigned.map((row) => row.source_code));
            const needle = this.search.trim().toLowerCase();

            return this.selectable.filter((source) => !taken.has(source.code)
                && (needle === ''
                    || source.name.toLowerCase().includes(needle)
                    || source.code.toLowerCase().includes(needle)));
        },

        assign(code: string): void {
            const source = this.selectable.find((s) => s.code === code);
            if (!source || this.assigned.some((row) => row.source_code === code)) {
                return;
            }
            this.assigned = [...this.assigned, {
                source_code: source.code,
                name: source.name,
                quantity: 0,
                status: 1,
                notify_stock_qty: this.notifyDefault,
                notify_use_default: true,
            }];
        },

        unassign(index: number): void {
            this.assigned = this.assigned.filter((_, i) => i !== index);
        },

        init(this: ProductSourcesState): void {
            const store = window.Alpine?.store('nebulaModels') as NebulaModelStore | undefined;
            store?.register(MODEL_KEY, { serialize: () => serializeSources(this.assigned) });
        },

        destroy(): void {
            const store = window.Alpine?.store('nebulaModels') as NebulaModelStore | undefined;
            store?.unregister(MODEL_KEY);
        },
    };
}

export function registerProductSources(): void {
    const install = (): void => {
        window.Alpine?.data('nebulaProductSources', createProductSources);
    };

    document.addEventListener('alpine:init', install);
}
