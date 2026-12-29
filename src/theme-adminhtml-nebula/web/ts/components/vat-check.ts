/**
 * The Validate VAT Number button of New Order and the order address page.
 *
 * Rendered by Nebula_Theme::order/partials/vat-check.phtml. New Order mixes createVatCheck() into
 * its address panel; the order address page wraps the field in nebulaVatField.
 */

export interface VatCheckState {
    vatMessage: string;
    vatValid: boolean;
    vatBusy: boolean;
    validateVat(button: HTMLElement, country: string, vat: string): Promise<void>;
}

export interface VatFieldState extends VatCheckState {
    vatId: string;
}

interface VatAnswer {
    valid?: boolean;
    success?: boolean;
}

export function createVatCheck(): VatCheckState {
    return {
        vatMessage: '',
        vatValid: false,
        vatBusy: false,

        /**
         * Ask core's advanced VAT validator whether the typed number is valid for the selected
         * country and show the answer under the field. Core also offered to move the customer to
         * the group the number maps to; that prompt is not rebuilt, the group stays as chosen.
         *
         * @param button the Validate VAT Number button, carrying the url, store id and messages
         * @param country the selected country code
         * @param vat the typed VAT number
         */
        async validateVat(this: VatCheckState, button: HTMLElement, country: string, vat: string): Promise<void> {
            const { url, storeId, validMessage, invalidMessage, failedMessage } = button.dataset;
            if (!url || this.vatBusy) {
                return;
            }

            const body = new URLSearchParams({
                country,
                vat,
                form_key: document.querySelector<HTMLInputElement>('[name=form_key]')?.value ?? '',
            });
            if (storeId) {
                body.set('store_id', storeId);
            }

            this.vatBusy = true;
            try {
                const resp = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body,
                });
                const data = await resp.json() as VatAnswer;
                this.vatValid = data.valid === true;
                if (this.vatValid) {
                    this.vatMessage = validMessage ?? '';
                } else if (data.success === true) {
                    this.vatMessage = (invalidMessage ?? '').replace('%s', vat);
                } else {
                    this.vatMessage = failedMessage ?? '';
                }
            } catch (e) {
                console.error('[nebula] VAT validation failed', e);
                this.vatValid = false;
                this.vatMessage = failedMessage ?? '';
            } finally {
                this.vatBusy = false;
            }
        },
    };
}

export function registerVatField(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('nebulaVatField', (vatId: string = ''): VatFieldState => ({ vatId, ...createVatCheck() }));
    });
}
