/**
 * `nebulaOrderAddProducts` — submit bridge for the order-create "Add Products"
 * picker. The picker (nebulaSelection) renders inside the admin #edit_form, so a
 * nested <form> is illegal and would post the outer order form. Instead this
 * scrapes the picker's staged hidden inputs (item[i][id|position|qty]) and posts
 * them — with the admin form_key — to the add-to-quote controller.
 *
 * A staged product that needs choices first (options, selections, quantities,
 * links) is walked through the Configure dialog, one product at a time, and its
 * choices are posted under the same item[i] row. Cancelling the dialog posts
 * nothing, so the staged list stays as it was.
 *
 * The post goes through postOrderCreateAjax, so the products land and the cart,
 * methods and summary update in place instead of reloading the page. The form_key
 * still matters: a POST without it is bounced to the dashboard before the
 * controller runs (see util/admin-post).
 */

import { postOrderCreateAjax } from '../util/order-create-ajax';
import { t } from '../i18n';
import { createConfigureDialog } from './configure-dialog';
import { buyRequestFields, needsConfiguration, type ConfigureProduct } from './order-configure';

interface AddProductsConfig {
    postUrl?: string;
    configurationUrl?: string;
}

interface StagedRow {
    row: string;
    productId: string;
}

/**
 * @param {HTMLElement} root
 * @returns {{ fields: Record<string, string>, rows: StagedRow[] }} the picker's staged inputs, and one entry per row
 */
function readStaged(root: HTMLElement): { fields: Record<string, string>; rows: StagedRow[] } {
    const fields: Record<string, string> = {};
    const rows: StagedRow[] = [];
    root.querySelectorAll<HTMLInputElement>('input[name^="item["]').forEach((input) => {
        fields[input.name] = input.value;
        const match = /^item\[([^\]]+)\]\[id\]$/.exec(input.name);
        if (match?.[1] !== undefined) rows.push({ row: match[1], productId: input.value });
    });

    return { fields, rows };
}

/**
 * @param {string} url the configuration endpoint, secret key included
 * @param {string[]} productIds
 * @returns {Promise<ConfigureProduct[]>} what each product needs; empty when the request fails
 */
async function fetchConfiguration(url: string, productIds: string[]): Promise<ConfigureProduct[]> {
    const query = productIds.map((id) => 'ids[]=' + encodeURIComponent(id)).join('&');
    try {
        const response = await fetch(url + (url.includes('?') ? '&' : '?') + query, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!response.ok) return [];
        const body = (await response.json()) as { products?: ConfigureProduct[] };
        return body.products ?? [];
    } catch {
        return [];
    }
}

export function registerOrderAddProducts(): void {
    const install = (): void => {
        window.Alpine?.data('nebulaOrderAddProducts', (config: AddProductsConfig = {}) => ({
            postUrl: config.postUrl ?? '',
            configurationUrl: config.configurationUrl ?? '',
            loading: false,
            ...createConfigureDialog(),

            async submit(): Promise<void> {
                const root = (this as unknown as { $root: HTMLElement }).$root;
                const { fields, rows } = readStaged(root);
                if (rows.length === 0 || this.loading) {
                    return;
                }

                // A failed lookup posts the rows as they are; the controller then names each one it could not add.
                this.loading = true;
                const described = this.configurationUrl
                    ? await fetchConfiguration(this.configurationUrl, rows.map((r) => r.productId))
                    : [];
                this.loading = false;
                const byId = new Map(described.map((p) => [p.id, p]));
                const pending = rows.filter((r) => {
                    const product = byId.get(r.productId);
                    return product !== undefined && needsConfiguration(product);
                });

                for (const [i, row] of pending.entries()) {
                    const product = byId.get(row.productId) as ConfigureProduct;
                    this.step = pending.length > 1 ? t('Product %1 of %2', i + 1, pending.length) : '';
                    const draft = await this.configure(product);
                    if (draft === null) {
                        return;
                    }
                    Object.assign(fields, buyRequestFields(product, draft, row.row));
                }

                void postOrderCreateAjax(this.postUrl, fields);
            },

        }));
    };

    if (window.Alpine) {
        install();
    } else {
        document.addEventListener('alpine:init', install);
    }
}
