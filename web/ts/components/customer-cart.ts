/**
 * `nebulaCustomerCart` — the customer edit page's Shopping Cart tab, with core's per-line Configure.
 *
 * A line whose product has something to choose opens the shared Configure dialog on what the line holds now
 * (`nebula/customerCart/item`), and its choices are posted as core's add-to-cart fields to
 * `nebula/customerCart/update`, which reconfigures the line as core's composite cart update does. The tab
 * re-renders from the cart the update answers with.
 */

import { t } from '../i18n';
import { readFormKey } from '../util/admin-post';
import { createConfigureDialog } from './configure-dialog';
import {
    buyRequestFieldsUnder,
    draftFromBuyRequest,
    keptFileFields,
    type BuyRequest,
    type ConfigureProduct,
} from './order-configure';

export interface CustomerCartLine {
    id: number;
    name: string;
    sku: string;
    qty: number;
    price_formatted: string;
    subtotal_formatted: string;
    options: { label: string; value: string }[];
    configurable: boolean;
}

interface CustomerCartConfig {
    items?: CustomerCartLine[];
    cartTotal?: string;
    customerId?: string;
    itemUrl?: string;
    updateUrl?: string;
}

interface ItemResponse {
    ok?: boolean;
    message?: string;
    product?: ConfigureProduct | null;
    buyRequest?: BuyRequest;
    qty?: number;
}

interface UpdateResponse {
    ok?: boolean;
    message?: string;
    cart?: { items?: CustomerCartLine[]; cart_total_formatted?: string };
}

/**
 * @param {string} url
 * @param {Record<string, string>} params
 * @returns {string} the url with the params added to its query
 */
function withQuery(url: string, params: Record<string, string>): string {
    const query = Object.entries(params).map(([k, v]) => `${encodeURIComponent(k)}=${encodeURIComponent(v)}`).join('&');

    return url + (url.includes('?') ? '&' : '?') + query;
}

/**
 * The tab's state and actions.
 *
 * @param {CustomerCartConfig} config the lines, the customer and the two endpoints
 * @returns {object} the Alpine component
 */
export function createCustomerCart(config: CustomerCartConfig = {}) {
    return {
        ...createConfigureDialog(),
        items: config.items ?? [],
        cartTotal: config.cartTotal ?? '',
        busyId: 0,
        message: '',

        /**
         * Opens the Configure dialog on a line's current choices and saves what the admin confirms.
         *
         * @param {number} itemId the quote item
         */
        async configureLine(itemId: number): Promise<void> {
            if (this.busyId !== 0) return;
            this.busyId = itemId;
            this.message = '';
            try {
                const line = await this.fetchLine(itemId);
                if (line?.ok !== true || !line.product) {
                    this.message = line?.message ?? t('The cart line could not be loaded.');
                    return;
                }
                const draft = await this.configure(line.product, draftFromBuyRequest(line.product, line.buyRequest ?? {}));
                if (draft === null) return;

                const fields: Record<string, string> = {
                    ...buyRequestFieldsUnder(line.product, draft, ''),
                    ...keptFileFields(line.product, line.buyRequest ?? {}),
                    qty: String(line.qty ?? 1),
                };
                const updated = await this.postUpdate(itemId, fields);
                if (updated?.ok !== true) {
                    this.message = updated?.message ?? t('The cart line could not be updated.');
                    return;
                }
                this.items = updated.cart?.items ?? this.items;
                this.cartTotal = updated.cart?.cart_total_formatted ?? this.cartTotal;
            } finally {
                this.busyId = 0;
            }
        },

        /**
         * @param {number} itemId
         * @returns {Promise<ItemResponse | null>}
         */
        async fetchLine(itemId: number): Promise<ItemResponse | null> {
            try {
                const response = await fetch(withQuery(config.itemUrl ?? '', { customer_id: config.customerId ?? '', item_id: String(itemId) }), {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                return response.ok ? ((await response.json()) as ItemResponse) : null;
            } catch {
                return null;
            }
        },

        /**
         * @param {number} itemId
         * @param {Record<string, string>} fields core's add-to-cart fields, qty included
         * @returns {Promise<UpdateResponse | null>}
         */
        async postUpdate(itemId: number, fields: Record<string, string>): Promise<UpdateResponse | null> {
            const body = new FormData();
            body.append('form_key', readFormKey());
            body.append('customer_id', config.customerId ?? '');
            body.append('item_id', String(itemId));
            Object.entries(fields).forEach(([name, value]) => body.append(name, value));
            try {
                const response = await fetch(config.updateUrl ?? '', {
                    method: 'POST',
                    body,
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                return response.ok ? ((await response.json()) as UpdateResponse) : null;
            } catch {
                return null;
            }
        },
    };
}

export function registerCustomerCart(): void {
    const install = (): void => {
        window.Alpine?.data('nebulaCustomerCart', createCustomerCart);
    };

    if (window.Alpine) {
        install();
    } else {
        document.addEventListener('alpine:init', install);
    }
}
