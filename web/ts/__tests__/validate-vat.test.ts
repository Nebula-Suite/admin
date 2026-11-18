import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createValidateVat } from '../components/validate-vat';

/**
 * The button posts the merchant country and VAT number to core's validate controller and
 * prints the answer in #validation_result, the element core's config js.phtml also drives.
 */
describe('createValidateVat', () => {
    const config = {
        url: '/admin/customer/system_config_validatevat/validate',
        countryField: 'general_store_information_merchant_country',
        vatField: 'general_store_information_merchant_vat_number',
        euCountries: ['NL', 'DE'],
        errorMessage: 'Error during VAT Number verification.',
    };

    beforeEach(() => {
        document.body.innerHTML = `
            <input name="form_key" value="k1">
            <select id="${config.countryField}">
                <option value="NL" selected>NL</option><option value="DE">DE</option><option value="US">US</option>
            </select>
            <input id="${config.vatField}" value="NL123">
            <div id="vat-root">
                <p class="admin__field-error hidden" id="validation_result"></p>
                <button class="action-validate-vat" type="button" style="display:none"></button>
            </div>`;
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    const answer = (body: Record<string, unknown>) =>
        vi.fn().mockResolvedValue({ json: () => Promise.resolve(body) });
    const result = () => document.getElementById('validation_result') as HTMLElement;

    it('posts country, number and form key', async () => {
        const fetchMock = answer({ valid: 1, message: 'ok' });
        vi.stubGlobal('fetch', fetchMock);

        await createValidateVat(config).validate();

        expect(fetchMock.mock.calls[0]?.[0]).toBe(config.url);
        const body = fetchMock.mock.calls[0]?.[1]?.body as URLSearchParams;
        expect(body.get('country')).toBe('NL');
        expect(body.get('vat')).toBe('NL123');
        expect(body.get('form_key')).toBe('k1');
    });

    it('shows a valid answer as a green note', async () => {
        vi.stubGlobal('fetch', answer({ valid: 1, message: 'VAT Number is valid.' }));

        await createValidateVat(config).validate();

        expect(result().textContent).toBe('VAT Number is valid.');
        expect(result().classList.contains('hidden')).toBe(false);
        expect(result().classList.contains('admin__field-error')).toBe(false);
        expect(result().classList.contains('note')).toBe(true);
        expect(result().style.color).toBe('green');
    });

    it('shows an invalid answer as an error', async () => {
        vi.stubGlobal('fetch', answer({ valid: 0, message: 'Invalid VAT Number.' }));

        await createValidateVat(config).validate();

        expect(result().textContent).toBe('Invalid VAT Number.');
        expect(result().classList.contains('admin__field-error')).toBe(true);
        expect(result().style.color).toBe('');
    });

    it('falls back to the error message when the request fails', async () => {
        vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new Error('offline')));
        vi.spyOn(console, 'error').mockImplementation(() => undefined);

        await createValidateVat(config).validate();

        expect(result().textContent).toBe(config.errorMessage);
        expect(result().classList.contains('admin__field-error')).toBe(true);
    });

    describe('show and hide', () => {
        const button = () => document.querySelector('.action-validate-vat') as HTMLElement;
        const country = () => document.getElementById(config.countryField) as HTMLSelectElement;
        const start = () => {
            const state = createValidateVat(config);
            state.$el = document.getElementById('vat-root') as HTMLElement;
            state.init();
        };
        const choose = (code: string) => {
            country().value = code;
            country().dispatchEvent(new Event('change'));
        };

        it('shows the button on load for an EU country', () => {
            start();

            expect(button().style.display).toBe('block');
        });

        it('hides the button and the result outside the EU and shows them again inside', () => {
            start();

            choose('US');
            expect(button().style.display).toBe('none');
            expect(result().style.display).toBe('none');

            result().textContent = 'Invalid VAT Number.';
            choose('DE');
            expect(button().style.display).toBe('block');
            expect(result().style.display).toBe('block');
            expect(result().textContent).toBe('');
            expect(result().classList.contains('admin__field-error')).toBe(false);
        });
    });
});
