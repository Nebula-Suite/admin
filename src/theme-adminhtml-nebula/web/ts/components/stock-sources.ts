/**
 * nebulaStockSources — the Assigned Sources list on the stock form.
 *
 * Replaces core's dynamic-rows grid plus its "Assign Sources" modal, which is a
 * whole source listing inside a dialog for what is, in practice, picking a
 * handful of rows from a short list.
 *
 * Priority is the position in the list, not a number the admin types. That is
 * what core stores after its drag-and-drop reorder (`StockSaveProcessor` falls
 * back to `position` when `priority` is empty), and it is the order the source
 * selection algorithm walks, so a list you can reorder says the true thing and
 * a set of free-typed integers does not.
 *
 * The rows post as ordinary hidden inputs rendered by `x-for`, the same way the
 * tax-rate and source-location snippets post — no serializer hook, because the
 * inputs are inside the form and the browser submits them.
 */

interface StockSourceRow {
    source_code: string;
    name: string;
}

interface StockSourcesConfig {
    assigned?: StockSourceRow[];
    selectable?: { code: string; name: string }[];
    locked?: boolean;
}

export interface StockSourcesState {
    assigned: StockSourceRow[];
    selectable: { code: string; name: string }[];
    locked: boolean;
    search: string;
    readonly available: { code: string; name: string }[];
    assign(code: string): void;
    unassign(index: number): void;
    moveUp(index: number): void;
    moveDown(index: number): void;
}

export function createStockSources(config: StockSourcesConfig = {}): StockSourcesState {
    // Read and write through `this` only — a getter closing over the returned
    // object registers no Alpine dependency and the list silently stops
    // updating (see the country/region component for the same note).
    return {
        assigned: config.assigned ?? [],
        selectable: config.selectable ?? [],
        locked: config.locked ?? false,
        search: '',

        get available(): { code: string; name: string }[] {
            const taken = new Set(this.assigned.map((row) => row.source_code));
            const needle = this.search.trim().toLowerCase();

            return this.selectable.filter((source) => {
                if (taken.has(source.code)) {
                    return false;
                }
                if (needle === '') {
                    return true;
                }

                return source.name.toLowerCase().includes(needle)
                    || source.code.toLowerCase().includes(needle);
            });
        },

        assign(code: string): void {
            const source = this.selectable.find((s) => s.code === code);
            if (!source || this.assigned.some((row) => row.source_code === code)) {
                return;
            }
            this.assigned = [...this.assigned, { source_code: source.code, name: source.name }];
        },

        unassign(index: number): void {
            this.assigned = this.assigned.filter((_, i) => i !== index);
        },

        moveUp(index: number): void {
            if (index <= 0) {
                return;
            }
            const next = [...this.assigned];
            const moved = next[index];
            const above = next[index - 1];
            if (!moved || !above) {
                return;
            }
            next[index - 1] = moved;
            next[index] = above;
            this.assigned = next;
        },

        moveDown(index: number): void {
            if (index >= this.assigned.length - 1) {
                return;
            }
            const next = [...this.assigned];
            const moved = next[index];
            const below = next[index + 1];
            if (!moved || !below) {
                return;
            }
            next[index + 1] = moved;
            next[index] = below;
            this.assigned = next;
        },
    };
}

export function registerStockSources(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data(
            'nebulaStockSources',
            (config: StockSourcesConfig) => createStockSources(config)
        );
    });
}
