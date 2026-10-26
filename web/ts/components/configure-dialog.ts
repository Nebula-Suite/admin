/**
 * The Configure dialog's state and actions, shared by every screen that asks for a product's choices: order
 * create's Add to Order and a customer's cart line. The markup is `Nebula_Theme::configure/dialog.phtml`, and it
 * needs `x-ref="configure"` on its `<dialog>`; the rules are in `order-configure.ts`.
 */

import {
    availableValues,
    draftErrors,
    initialDraft,
    isMultiBundleInput,
    isMultiOptionType,
    type BundleSection,
    type ConfigurableSection,
    type ConfigureDraft,
    type ConfigureProduct,
} from './order-configure';

type BundleOption = BundleSection['options'][number];

/**
 * @returns {object} the dialog's state and methods, to spread into an Alpine component
 */
export function createConfigureDialog() {
    return {
        /** The product the dialog shows, and the admin's choices for it. */
        product: null as ConfigureProduct | null,
        draft: initialDraft({ id: '', name: '', sku: '', type: '', sections: [] }),
        errors: [] as string[],
        step: '',
        resolveDialog: null as ((draft: ConfigureDraft | null) => void) | null,

        /**
         * Opens the dialog for one product.
         *
         * @param {ConfigureProduct} product
         * @param {ConfigureDraft} [start] the choices to open on; the product's defaults when omitted
         * @returns {Promise<ConfigureDraft | null>} the choices, or null when the admin cancelled
         */
        configure(product: ConfigureProduct, start?: ConfigureDraft): Promise<ConfigureDraft | null> {
            this.product = product;
            this.draft = start ?? initialDraft(product);
            this.errors = [];
            (this as unknown as { $refs: Record<string, HTMLDialogElement> }).$refs['configure']?.showModal();

            return new Promise((resolve) => {
                this.resolveDialog = resolve;
            });
        },

        confirm(): void {
            if (this.product === null) return;
            this.errors = draftErrors(this.product, this.draft);
            if (this.errors.length > 0) return;
            this.close(this.draft);
        },

        cancel(): void {
            this.close(null);
        },

        /**
         * Enter in a field confirms the dialog. The dialog can sit inside a page's form, the customer edit form
         * for one, which Enter would submit as soon as that form has a default button.
         *
         * @param {KeyboardEvent} event
         */
        onEnter(event: KeyboardEvent): void {
            if (!(event.target instanceof HTMLInputElement)) return;
            event.preventDefault();
            this.confirm();
        },

        /**
         * @param {ConfigureDraft | null} result
         */
        close(result: ConfigureDraft | null): void {
            (this as unknown as { $refs: Record<string, HTMLDialogElement> }).$refs['configure']?.close();
            const resolve = this.resolveDialog;
            this.resolveDialog = null;
            this.product = null;
            resolve?.(result);
        },

        /**
         * @param {ConfigurableSection} section
         * @param {string} attributeId
         * @param {string} valueId
         * @returns {boolean} false when no salable variant has this value with the other choices made
         */
        isAvailable(section: ConfigurableSection, attributeId: string, valueId: string): boolean {
            return availableValues(section, this.draft.superAttribute, attributeId).includes(valueId);
        },

        isMultiBundle: isMultiBundleInput,

        /**
         * @param {string} optionId
         * @param {string} valueId
         * @returns {boolean}
         */
        hasOptionValue(optionId: string, valueId: string): boolean {
            const current = this.draft.options[optionId];
            return Array.isArray(current) && current.includes(valueId);
        },
        isMultiOption: isMultiOptionType,

        /**
         * Picks or unpicks a selection. A single-choice option takes the chosen selection's default quantity,
         * as core's storefront form does.
         *
         * @param {BundleOption} option
         * @param {string} selectionId '' for "None" on an optional single-choice option
         */
        toggleSelection(option: BundleOption, selectionId: string): void {
            const picked = this.draft.bundleOption[option.id] ?? [];
            if (isMultiBundleInput(option.input)) {
                this.draft.bundleOption[option.id] = picked.includes(selectionId)
                    ? picked.filter((id) => id !== selectionId)
                    : [...picked, selectionId];
                return;
            }
            this.draft.bundleOption[option.id] = selectionId === '' ? [] : [selectionId];
            this.draft.bundleQty[option.id] = option.selections.find((s) => s.id === selectionId)?.qty || 1;
        },

        /**
         * @param {BundleOption} option
         * @returns {boolean} true when the picked selection lets the quantity be changed
         */
        canChangeBundleQty(option: BundleOption): boolean {
            const picked = this.draft.bundleOption[option.id]?.[0];
            return option.selections.some((s) => s.id === picked && s.canChangeQty);
        },

        /**
         * @param {string} optionId
         * @param {string} selectionId
         * @returns {boolean}
         */
        isPicked(optionId: string, selectionId: string): boolean {
            return (this.draft.bundleOption[optionId] ?? []).includes(selectionId);
        },

        /**
         * @param {string} optionId
         * @param {string} valueId
         */
        toggleOptionValue(optionId: string, valueId: string): void {
            const current = this.draft.options[optionId];
            const picked = Array.isArray(current) ? current : [];
            this.draft.options[optionId] = picked.includes(valueId)
                ? picked.filter((id) => id !== valueId)
                : [...picked, valueId];
        },

        /**
         * @param {string} linkId
         */
        toggleLink(linkId: string): void {
            this.draft.links = this.draft.links.includes(linkId)
                ? this.draft.links.filter((id) => id !== linkId)
                : [...this.draft.links, linkId];
        },
    };
}
