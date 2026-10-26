/**
 * What the product form's summary rails share: the bundle builder's and the downloadable
 * section's price range and problem list. A rail prices from fields that live in other
 * sections of the form, so it reads them through the model store.
 */

import type { NebulaModelStore } from '../../models';

export interface Problem {
    level: 'error' | 'warning';
    text: string;
}

/**
 * @param {string} template a message with %1, %2 placeholders
 * @param {...(string|number)} args the values for the placeholders, in order
 * @returns {string} the message with its placeholders filled
 */
export const fill = (template: string, ...args: Array<string | number>): string =>
    template.replace(/%(\d)/g, (m, i: string) => String(args[Number(i) - 1] ?? m));

/**
 * @param {Problem[]} problems
 * @returns {Problem[]} the same problems, errors first, otherwise in the order found
 */
export const errorsFirst = (problems: Problem[]): Problem[] =>
    problems.sort((a, b) => (a.level === b.level ? 0 : a.level === 'error' ? -1 : 1));

/**
 * Reads what the other form models would post under the given names. A disabled field
 * serializes nothing, so a name it owns is then absent from the result.
 *
 * @param {unknown} self the asking model, skipped so it does not read itself
 * @param {string[]} names posted field names, for example `product[price]`
 * @returns {Record<string, string>} each name found, with its posted value
 */
export function readFormValues(self: unknown, names: string[]): Record<string, string> {
    const models = window.Alpine?.store('nebulaModels') as NebulaModelStore | undefined;
    const found: Record<string, string> = {};
    Object.values(models?._models ?? {}).forEach((model) => {
        if ((model as unknown) === self) return;
        (model.serialize?.() ?? []).forEach((pair) => {
            if (names.includes(pair.name)) found[pair.name] = String(pair.value);
        });
    });
    return found;
}

/**
 * Calls `read` whenever the form around `el` changes, so a rail follows fields it does not own.
 * A click can flip a switch whose model updates after the event, hence the microtask.
 *
 * @param {HTMLElement|undefined} el an element inside the product form
 * @param {() => void} read
 */
export function followForm(el: HTMLElement | undefined, read: () => void): void {
    const form = el?.closest('form');
    form?.addEventListener('input', read);
    form?.addEventListener('click', () => queueMicrotask(read));
}
