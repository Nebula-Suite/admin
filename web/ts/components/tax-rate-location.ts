/**
 * nebulaTaxRateLocation — the two live dependencies on the tax rate form.
 *
 * State is a select for countries that have regions and a free-text box for
 * those that do not, so changing the country has to swap the control and clear
 * whatever the previous country's answer was. The postcode is either one field
 * or a from/to pair, decided by the range toggle.
 *
 * The region map arrives inlined, so neither depends on a request. Core does
 * the same job with a RequireJS widget the theme does not load.
 */

interface RegionOption {
    value: string;
    label: string;
}

/** country code => region id => region name, built by the TaxRateLocation view model. */
type RegionMap = Record<string, Record<string, string>>;

interface TaxRateLocationConfig {
    country?: string;
    region?: string;
    postcode?: string;
    isRange?: boolean;
    zipFrom?: string;
    zipTo?: string;
    regions?: RegionMap;
}

export interface TaxRateLocationState {
    country: string;
    region: string;
    postcode: string;
    isRange: boolean;
    zipFrom: string;
    zipTo: string;
    regions: RegionMap;
    readonly regionOptions: RegionOption[];
    readonly hasRegions: boolean;
    onCountryChange(): void;
}

export function createTaxRateLocation(config: TaxRateLocationConfig = {}): TaxRateLocationState {
    // Everything below reads and writes through `this`, never through a
    // closed-over reference to the returned object. Alpine hands the component
    // to the template as a reactive proxy; a getter that reads the raw object
    // instead returns the right value but registers no dependency, so `x-show`
    // and `x-for` never re-evaluate. This file had that bug: picking a country
    // with states left the free-text box on screen and the region select empty,
    // while the component's own state was correct. Found on the order address
    // form, which was written from this one.
    return {
        country: config.country ?? '',
        region: config.region ?? '',
        postcode: config.postcode ?? '*',
        isRange: Boolean(config.isRange),
        zipFrom: config.zipFrom ?? '',
        zipTo: config.zipTo ?? '',
        regions: config.regions ?? {},

        get hasRegions(): boolean {
            const forCountry = this.regions[this.country];

            return !!forCountry && Object.keys(forCountry).length > 0;
        },

        get regionOptions(): RegionOption[] {
            const forCountry = this.regions[this.country];
            if (!forCountry) {
                return [];
            }

            return Object.entries(forCountry).map(([id, name]) => ({
                value: id,
                label: name,
            }));
        },

        // Driven from the select's own @change rather than a watcher, so the
        // region is only cleared when someone actually picks a country. An edit
        // arrives with both already set, and wiping the region on load would
        // silently widen the rate from one state to the whole country.
        onCountryChange(): void {
            this.region = this.hasRegions ? '0' : '';
        },
    };
}

export function registerTaxRateLocation(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data(
            'nebulaTaxRateLocation',
            (config: TaxRateLocationConfig) => createTaxRateLocation(config)
        );
    });
}
