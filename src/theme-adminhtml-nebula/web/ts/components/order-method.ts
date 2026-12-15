/**
 * `nebulaOrderMethod` — shipping/payment method selection bridge. The method
 * cards live inside the admin #edit_form, so selecting one posts (with the admin
 * form_key, via postOrderCreateForm, which also carries the address panels'
 * current values) to a PRG controller (set the method / fetch rates),
 * which updates the quote and redirects back. v1 redirect-per-mutation; reactive
 * updates are the booked Phase F follow-up.
 */

import { postOrderCreateAjax } from '../util/order-create-ajax';

interface MethodConfig {
    /** PRG endpoint that sets the chosen method (needs a `method` field). */
    url?: string;
}

export function registerOrderMethod(): void {
    const install = (): void => {
        window.Alpine?.data('nebulaOrderMethod', (config: MethodConfig = {}) => ({
            url: config.url ?? '',

            /** Choose a method code (posts to the configured set-method endpoint). */
            choose(code: string): void {
                void postOrderCreateAjax(this.url, { method: code });
            },

            /** Post to a fieldless endpoint (e.g. collect shipping rates). */
            postTo(url: string): void {
                void postOrderCreateAjax(url, {});
            },
        }));
    };

    if (window.Alpine) {
        install();
    } else {
        document.addEventListener('alpine:init', install);
    }
}
