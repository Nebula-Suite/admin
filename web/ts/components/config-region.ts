/**
 * nebulaConfigRegion: reloads a config region field when its country changes.
 *
 * Core does this from `system/config/js.phtml`, a prototype/require() script the
 * theme removes. The paired ids are `<prefix>country_id` and `<prefix>region_id`,
 * as core pairs them, plus Tax's `tax_defaults_country` and `tax_defaults_region`
 * (core drove those from an inline RegionUpdater script that cannot run here).
 * A country with regions turns the region control into a select; one without
 * turns it back into a text box.
 */

const TAX_COUNTRY = 'tax_defaults_country';
const TAX_REGION = 'tax_defaults_region';
const COUNTRY_SELECTOR = `select.countries, select#${TAX_COUNTRY}`;

interface RegionOption {
    value: string;
    label: string;
}

export interface ConfigRegionState {
    url: string;
    $el: HTMLElement;
    init(): void;
    reload(country: HTMLSelectElement, clear: boolean): Promise<void>;
    onChange(event: Event): Promise<void>;
}

/**
 * @param {HTMLSelectElement} country A country select.
 * @returns {HTMLElement | null} The region control paired with it, if any.
 */
function regionFor(country: HTMLSelectElement): HTMLElement | null {
    const id = country.id === TAX_COUNTRY ? TAX_REGION : country.id.replace(/country_id$/, 'region_id');
    return id === country.id ? null : document.getElementById(id);
}

/**
 * The tax default region is always a select that keeps its "*" (any region) option, so
 * only the regions after it are swapped.
 *
 * @param {HTMLSelectElement} select The tax default region select.
 * @param {RegionOption[]} options Regions of the picked country.
 */
function fillTaxRegion(select: HTMLSelectElement, options: RegionOption[]): void {
    const current = select.value;
    while (select.options.length > 1) select.remove(1);
    for (const option of options) {
        if (!option.value || !option.label) continue;
        const el = document.createElement('option');
        el.value = option.value;
        el.textContent = option.label;
        select.add(el);
    }
    select.value = [...select.options].some((o) => o.value === current) ? current : (select.options[0]?.value ?? '');
}

/**
 * @param {string} name The region control's name attribute.
 * @param {string} id The region control's id.
 * @param {string} title The region control's title.
 * @param {boolean} disabled Whether the control is disabled (inherit checkbox ticked).
 * @param {RegionOption[]} options Regions of the picked country, empty for none.
 * @param {string} current The value the control held before the swap.
 * @returns {HTMLSelectElement | HTMLInputElement} The replacement control.
 */
function buildRegionControl(
    name: string,
    id: string,
    title: string,
    disabled: boolean,
    options: RegionOption[],
    current: string
): HTMLSelectElement | HTMLInputElement {
    if (options.length === 0) {
        const input = document.createElement('input');
        input.type = 'text';
        input.className = 'input-text';
        input.name = name;
        input.id = id;
        input.title = title;
        input.disabled = disabled;
        return input;
    }

    const select = document.createElement('select');
    select.className = 'required-entry select';
    select.name = name;
    select.id = id;
    select.title = title;
    select.disabled = disabled;
    for (const option of options) {
        if (!option.label) continue;
        const el = document.createElement('option');
        el.value = option.value;
        el.textContent = option.label;
        el.selected = current !== '' && (current === option.value || current === option.label);
        select.add(el);
    }
    return select;
}

export function createConfigRegion(url = ''): ConfigRegionState {
    const latest = new Map<string, number>();

    return {
        url,
        $el: document.body,

        init(): void {
            this.$el.querySelectorAll<HTMLSelectElement>(COUNTRY_SELECTOR).forEach((country) => {
                void this.reload(country, false);
            });
        },

        async reload(country: HTMLSelectElement, clear: boolean): Promise<void> {
            const region = regionFor(country);
            if (!region || !this.url) return;

            const stamp = (latest.get(country.id) ?? 0) + 1;
            latest.set(country.id, stamp);

            let options: RegionOption[] = [];
            if (country.value) {
                try {
                    const resp = await fetch(`${this.url}parent/${encodeURIComponent(country.value)}`, {
                        credentials: 'same-origin',
                    });
                    options = (await resp.json()) as RegionOption[];
                } catch (e) {
                    console.warn('[nebula] config-region: region request failed', e);
                    return;
                }
            }
            if (latest.get(country.id) !== stamp) return;
            if (region instanceof HTMLSelectElement && region.id === TAX_REGION) {
                fillTaxRegion(region, options);
                return;
            }
            if (options.length === 0 && !clear) return;

            const control = region as HTMLInputElement | HTMLSelectElement;
            region.replaceWith(
                buildRegionControl(control.name, control.id, control.title, control.disabled, options, control.value)
            );
        },

        async onChange(event: Event): Promise<void> {
            const target = event.target;
            if (target instanceof HTMLInputElement && /country_id_inherit$/.test(target.id)) {
                if (!target.checked) {
                    for (const suffix of ['region_id', 'postcode']) {
                        const box = document.getElementById(target.id.replace(/country_id_inherit$/, `${suffix}_inherit`));
                        if (box instanceof HTMLInputElement && box.checked) box.click();
                    }
                }
                return;
            }
            if (target instanceof HTMLSelectElement && target.matches(COUNTRY_SELECTOR)) {
                await this.reload(target, true);
            }
        },
    };
}

export function registerConfigRegion(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('nebulaConfigRegion', (url?: string) => createConfigRegion(url));
    });
}
