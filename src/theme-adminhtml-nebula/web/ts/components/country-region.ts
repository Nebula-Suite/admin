/**
 * nebulaCountryRegion — the country/region pair, wherever an admin form has one.
 *
 * A country with regions gets a select bound to `regionId`; one without gets a
 * free-text box bound to `region`. Both controls always carry a name and both
 * always post; only their visibility swaps. Disabling the hidden one reads
 * cleaner and is wrong — a disabled control is not submitted, so switching from
 * a country with states to one without left the old `region_id` out of the POST
 * entirely and the save controller's `addData` kept the stale value, leaving a
 * Dutch address in California.
 *
 * Written for the edit-order-address page and now also the inventory source
 * form, which is why it is named for what it does rather than for the first
 * page that needed it. The template owns the input `name` attributes, so a form
 * that posts nested (`general[region_id]`) uses the same component as one that
 * posts flat.
 *
 * Distinct from `nebulaOrderAddress`, which is the order-*create* panel with an
 * address book, a same-as-billing mirror and a completeness chip.
 */

interface RegionOption {
    value: string;
    label: string;
}

/** country code => region id => region name, built by a ViewModel server-side. */
type RegionMap = Record<string, Record<string, string>>;

interface CountryRegionConfig {
    country?: string;
    regionId?: string;
    region?: string;
    regions?: RegionMap;
}

export interface CountryRegionState {
    country: string;
    regionId: string;
    region: string;
    regions: RegionMap;
    readonly regionOptions: RegionOption[];
    readonly hasRegions: boolean;
    onCountryChange(): void;
}

export function createCountryRegion(config: CountryRegionConfig = {}): CountryRegionState {
    // Everything below reads and writes through `this`, never through a
    // closed-over reference to the returned object. Alpine hands the component
    // to the template as a reactive proxy; a getter that reads the raw object
    // instead returns the right value but registers no dependency, so `x-show`
    // and `x-for` never re-evaluate. That failure is quiet — the state is
    // correct in the console and the page simply does not move.
    return {
        country: config.country ?? '',
        regionId: config.regionId ?? '',
        region: config.region ?? '',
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
        // arrives with both already set, and clearing on load would blank a
        // saved region the moment the page rendered.
        onCountryChange(): void {
            this.regionId = '';
            this.region = '';
        },
    };
}

export function registerCountryRegion(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data(
            'nebulaCountryRegion',
            (config: CountryRegionConfig) => createCountryRegion(config)
        );
    });
}
