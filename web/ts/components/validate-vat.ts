/**
 * nebulaValidateVat: Alpine factory for the Validate VAT Number button under
 * Stores > Configuration > General > Store Information.
 *
 * Replaces core's Prototype + RequireJS script, and the show/hide half of core's
 * config js.phtml, which Nebula removes from the config page: the button only shows
 * while the merchant country is an EU country.
 */

export interface NebulaValidateVatConfig {
    url: string;
    countryField: string;
    vatField: string;
    euCountries: string[];
    errorMessage: string;
}

interface VatResponse {
    valid?: number | boolean;
    message?: string;
}

export interface NebulaValidateVatState {
    $el?: HTMLElement;
    init(): void;
    validate(): Promise<void>;
}

function fieldValue(id: string): string {
    const el = document.getElementById(id);
    return el instanceof HTMLInputElement || el instanceof HTMLSelectElement ? el.value : '';
}

function showResult(valid: boolean, message: string): void {
    const el = document.getElementById('validation_result');
    if (!el) return;

    el.classList.remove('hidden');
    el.classList.toggle('admin__field-error', !valid);
    el.classList.toggle('note', valid);
    el.style.color = valid ? 'green' : '';
    el.textContent = message;
}

/**
 * Mirrors core's renderValidateVatNumberButton: the button and an emptied result line
 * for an EU country, both hidden otherwise.
 *
 * @param root the component root holding the button
 * @param euCountries country codes configured as EU
 * @param country the selected merchant country code
 */
function toggleForCountry(root: HTMLElement, euCountries: string[], country: string): void {
    const button = root.querySelector<HTMLElement>('.action-validate-vat');
    const result = document.getElementById('validation_result');
    const isEu = euCountries.includes(country);

    if (button) button.style.display = isEu ? 'block' : 'none';
    if (!result) return;

    result.style.display = isEu ? 'block' : 'none';
    if (isEu) {
        result.textContent = '';
        result.classList.remove('admin__field-error');
    }
}

export function createValidateVat(config: NebulaValidateVatConfig): NebulaValidateVatState {
    return {
        init(): void {
            const root = this.$el;
            const country = document.getElementById(config.countryField);
            if (!root || !(country instanceof HTMLSelectElement)) return;

            if (country.value) toggleForCountry(root, config.euCountries, country.value);
            country.addEventListener('change', () => toggleForCountry(root, config.euCountries, country.value));
        },

        async validate(): Promise<void> {
            const formKey = document.querySelector<HTMLInputElement>('[name=form_key]')?.value ?? '';
            try {
                const resp = await fetch(config.url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: new URLSearchParams({
                        country: fieldValue(config.countryField),
                        vat: fieldValue(config.vatField),
                        form_key: formKey,
                    }),
                });
                const data = await resp.json() as VatResponse;
                showResult(Number(data.valid) === 1, data.message ?? config.errorMessage);
            } catch (e) {
                console.error('[nebula] VAT validation failed', e);
                showResult(false, config.errorMessage);
            }
        },
    };
}

export function registerValidateVat(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('nebulaValidateVat', (config: NebulaValidateVatConfig) => createValidateVat(config));
    });
}
