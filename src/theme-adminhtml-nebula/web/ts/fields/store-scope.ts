/**
 * nebulaField_storeScope: the store view field drawn as chips over native checkboxes.
 *
 * The markup (field/store_scope.phtml) renders every checkbox once and names it `field[]`, so the
 * browser posts the selection itself and `serialize()` returns nothing. This component only mirrors
 * the checked inputs into `value` (required validation and snapshot/restore read it), keeps each
 * group box in its mixed state, and filters by search. It never redraws the list.
 */

import { createBaseField } from './base';
import type { NebulaFieldConfig, SerializedPair } from '../types';

interface ScopeText {
    all: string;
    none: string;
    some: string;
    more: string;
}

interface ScopeConfig extends NebulaFieldConfig {
    allValue?: string | null;
    total?: number;
    text?: Partial<ScopeText>;
}

/**
 * Fill `%1`, `%2`… placeholders the way Magento's `__()` does.
 * @param {string} pattern
 * @param {...(string|number)} args
 * @returns {string}
 */
function fill(pattern: string, ...args: (string | number)[]): string {
    return pattern.replace(/%(\d+)/g, (m, n: string) => String(args[Number(n) - 1] ?? m));
}

/**
 * Summary line under the field.
 * @param {string[]} names labels of the picked views, in list order
 * @param {boolean} allOn whether the All switch is on
 * @param {number} total number of store views offered
 * @param {ScopeText} text translated patterns
 * @returns {string}
 */
export function summarize(names: string[], allOn: boolean, total: number, text: ScopeText): string {
    if (allOn) return text.all;
    if (names.length === 0) return text.none;
    const list = names.length > 3 ? fill(text.more, names.slice(0, 3).join(', '), names.length - 3) : names.join(', ');
    return fill(text.some, names.length, total, list);
}

export function registerStoreScopeField(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('nebulaField_storeScope', (config: ScopeConfig = {}) => {
            const base = createBaseField(config);
            const baseInit = base.init;
            const allValue = config.allValue ?? null;
            const total = config.total ?? 0;
            const text: ScopeText = { all: '', none: '', some: '%1 of %2: %3', more: '%1 and %2 more', ...config.text };
            const initial = Array.isArray(config.value) ? (config.value as unknown[]).map(String) : [];

            return Object.assign(base, {
                value: initial as unknown,
                search: '',
                summary: '',
                allOn: allValue !== null && initial.includes(allValue),

                init(this: { $el: HTMLElement; sync(): void }): void {
                    baseInit.call(this as never);
                    this.sync();
                },

                /** @returns {HTMLInputElement[]} every view checkbox */
                views(this: { $el: HTMLElement }): HTMLInputElement[] {
                    return Array.from(this.$el.querySelectorAll<HTMLInputElement>('.nebula-scope-input'));
                },

                /**
                 * Taken views stay focusable but cannot be toggled.
                 * @param {MouseEvent} event
                 */
                guardTaken(event: MouseEvent): void {
                    const t = event.target as HTMLElement | null;
                    if (t instanceof HTMLInputElement && t.getAttribute('aria-disabled') === 'true') event.preventDefault();
                },

                /**
                 * Apply a group box to its views, then mirror the DOM into state.
                 * @param {Event} [event]
                 */
                sync(this: {
                    $el: HTMLElement; value: unknown; allOn: boolean; summary: string; views(): HTMLInputElement[];
                }, event?: Event): void {
                    const t = event?.target as HTMLInputElement | undefined;
                    const free = (fs: Element): HTMLInputElement[] =>
                        Array.from(fs.querySelectorAll<HTMLInputElement>('.nebula-scope-input:not([aria-disabled])'));
                    if (t?.hasAttribute('data-scope-group')) {
                        const fs = t.closest('fieldset');
                        if (fs) free(fs).forEach((x) => { x.checked = t.checked; });
                    }
                    const all = this.$el.querySelector<HTMLInputElement>('[data-scope-all]');
                    this.allOn = !!all?.checked;
                    this.$el.querySelectorAll('[data-scope-site]').forEach((fs) => {
                        const f = free(fs);
                        const on = f.filter((x) => x.checked).length;
                        const box = fs.querySelector<HTMLInputElement>('[data-scope-group]');
                        if (box) {
                            box.checked = on > 0 && on === f.length;
                            box.indeterminate = on > 0 && on < f.length;
                        }
                        const count = fs.querySelector('[data-scope-count]');
                        if (count) count.textContent = on + '/' + fs.querySelectorAll('.nebula-scope-input').length;
                    });
                    const picked = this.views().filter((x) => x.checked);
                    // The All switch excludes specific views: they stay checked underneath but do not post.
                    this.views().forEach((x) => { x.toggleAttribute('data-scope-off', this.allOn); x.name = this.allOn ? '' : x.dataset.name ?? (x.dataset.name = x.name); });
                    this.value = this.allOn && allValue !== null ? [allValue] : picked.map((x) => x.value);
                    const names = picked.map((x) => (x.labels?.[0]?.firstChild?.textContent ?? '').trim());
                    this.summary = summarize(names, this.allOn, total, text);
                },

                /** Hide chips and groups that do not match the search. */
                filter(this: { $el: HTMLElement; search: string }): void {
                    const q = this.search.trim().toLowerCase();
                    this.$el.querySelectorAll<HTMLElement>('[data-scope-site]').forEach((fs) => {
                        let any = false;
                        fs.querySelectorAll<HTMLElement>('li[data-q]').forEach((li) => {
                            li.hidden = q !== '' && !(li.dataset.q ?? '').includes(q);
                            any = any || !li.hidden;
                        });
                        fs.hidden = !any;
                    });
                },

                serialize(): SerializedPair[] {
                    return [];
                },
            });
        });
    });
}

export const __testables = { summarize, fill };
