/**
 * `nebulaOrderCart` — qty/remove bridge for the order-create cart. The cart
 * renders inside the admin #edit_form, so each mutation posts (with the admin
 * form_key, via postOrderCreateForm, which also carries the address
 * panels' current values) to a PRG controller that updates the quote and
 * redirects back. v1 redirect-per-mutation; reactive-partial updates are the
 * booked Phase F follow-up.
 */

import { postOrderCreateAjax } from '../util/order-create-ajax';

interface CartConfig {
    removeUrl?: string;
    updateUrl?: string;
}

export function registerOrderCart(): void {
    const install = (): void => {
        window.Alpine?.data('nebulaOrderCart', (config: CartConfig = {}) => ({
            removeUrl: config.removeUrl ?? '',
            updateUrl: config.updateUrl ?? '',

            remove(itemId: number): void {
                void postOrderCreateAjax(this.removeUrl, { item_id: itemId });
            },

            updateQty(itemId: number, qty: number | string): void {
                const q = Number(qty);
                if (!Number.isFinite(q)) return;
                void postOrderCreateAjax(this.updateUrl, { item_id: itemId, qty: q });
            },

        }));
    };

    if (window.Alpine) {
        install();
    } else {
        document.addEventListener('alpine:init', install);
    }
}
