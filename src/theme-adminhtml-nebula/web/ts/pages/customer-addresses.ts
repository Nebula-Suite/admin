/**
 * nebulaCustomerAddresses — customer edit addresses tab.
 */

import { createModal } from '../modal';
import type { NebulaModelStore } from '../models';
import type { FieldOption, ModalState, SerializedPair } from '../types';

interface CustomerAddress {
    id?: string | number | null;
    firstname?: string;
    lastname?: string;
    company?: string;
    telephone?: string;
    fax?: string;
    street?: string | string[];
    city?: string;
    region?: string;
    region_id?: string | number;
    postcode?: string;
    country_id?: string;
    /** Stands in for the id until the address is stored. */
    newKey?: string | undefined;
    /** Only changed addresses are posted, the server leaves the others alone. */
    changed?: boolean;
}

const FIELD = 'nebula_customer_addresses';
const POSTED_FIELDS = [
    'firstname',
    'lastname',
    'company',
    'city',
    'region',
    'region_id',
    'postcode',
    'country_id',
    'telephone',
    'fax',
] as const;

/**
 * @param addr An address of the form, stored or new.
 * @returns The id of a stored address, the temporary key of a new one.
 */
function addressKey(addr: CustomerAddress): string {
    return String(addr.id ?? addr.newKey ?? '');
}

/**
 * @param street The street as the server or the dialog gives it.
 * @returns One entry per street line.
 */
function streetLines(street: string | string[] | undefined): string[] {
    if (Array.isArray(street)) return street;
    return typeof street === 'string' ? street.split('\n') : [];
}

interface CustomerAddressesConfig {
    existingAddresses?: CustomerAddress[];
    defaultBilling?: string | number | null;
    defaultShipping?: string | number | null;
    countries?: FieldOption[];
    regionsByCountry?: Record<string, FieldOption[]>;
}

interface AddressesState extends ModalState {
    addresses: CustomerAddress[];
    removedIds: string[];
    newCount: number;
    defaultBilling: string;
    defaultShipping: string;
    countries: FieldOption[];
    regionsByCountry: Record<string, FieldOption[]>;
    editIndex: number | null;
    formFirstname: string;
    formLastname: string;
    formCompany: string;
    formTelephone: string;
    formFax: string;
    formStreet0: string;
    formStreet1: string;
    formCity: string;
    formRegion: string;
    formRegionId: string;
    formPostcode: string;
    formCountryId: string;
    formDefaultBilling: boolean;
    formDefaultShipping: boolean;
    readonly currentRegions: FieldOption[];
    readonly hasRegions: boolean;
    readonly canSave: boolean;
    init(): void;
    destroy(): void;
    resetForm(): void;
    openEditor(editIdx?: number): void;
    clearRegion(): void;
    saveAddress(): void;
    removeAddress(idx: number): void;
    setDefaultBilling(idx: number): void;
    setDefaultShipping(idx: number): void;
    isDefaultBilling(idx: number): boolean;
    isDefaultShipping(idx: number): boolean;
    formatStreet(addr: CustomerAddress): string;
    countryLabel(countryId: string): string;
    serialize(): SerializedPair[];
}

export function createCustomerAddresses(config: CustomerAddressesConfig): AddressesState {
    const modalMixin = createModal({
        size: 'lg',
        steps: [],
        onClose(this: ModalState): void {
            const self = this as unknown as AddressesState;
            self.resetForm();
            self.editIndex = null;
        },
    });

    const storedBilling = String(config.defaultBilling ?? '');
    const storedShipping = String(config.defaultShipping ?? '');

    const state: AddressesState = {
        ...modalMixin,
        addresses: config.existingAddresses ?? [],
        removedIds: [],
        newCount: 0,
        defaultBilling: storedBilling,
        defaultShipping: storedShipping,
        countries: config.countries ?? [],
        regionsByCountry: config.regionsByCountry ?? {},
        editIndex: null,

        formFirstname: '',
        formLastname: '',
        formCompany: '',
        formTelephone: '',
        formFax: '',
        formStreet0: '',
        formStreet1: '',
        formCity: '',
        formRegion: '',
        formRegionId: '',
        formPostcode: '',
        formCountryId: '',
        formDefaultBilling: false,
        formDefaultShipping: false,

        get currentRegions(): FieldOption[] {
            return this.regionsByCountry[this.formCountryId] ?? [];
        },

        get hasRegions(): boolean {
            return this.currentRegions.length > 0;
        },

        init(this: AddressesState): void {
            const models = window.Alpine.store('nebulaModels') as NebulaModelStore | undefined;
            if (models) models.register('section:addresses', this);
        },

        destroy(): void {
            const models = window.Alpine.store('nebulaModels') as NebulaModelStore | undefined;
            if (models) models.unregister('section:addresses');
        },

        resetForm(this: AddressesState): void {
            this.formFirstname = '';
            this.formLastname = '';
            this.formCompany = '';
            this.formTelephone = '';
            this.formFax = '';
            this.formStreet0 = '';
            this.formStreet1 = '';
            this.formCity = '';
            this.formRegion = '';
            this.formRegionId = '';
            this.formPostcode = '';
            this.formCountryId = '';
            this.formDefaultBilling = false;
            this.formDefaultShipping = false;
        },

        openEditor(this: AddressesState, editIdx?: number): void {
            this.editIndex = editIdx !== undefined ? editIdx : null;
            if (this.editIndex !== null) {
                const addr = this.addresses[this.editIndex];
                if (!addr) {
                    this.resetForm();
                    this.openModal();
                    return;
                }
                this.formFirstname = addr.firstname ?? '';
                this.formLastname = addr.lastname ?? '';
                this.formCompany = addr.company ?? '';
                this.formTelephone = addr.telephone ?? '';
                this.formFax = addr.fax ?? '';
                const street = streetLines(addr.street);
                this.formStreet0 = street[0] ?? '';
                this.formStreet1 = street[1] ?? '';
                this.formCity = addr.city ?? '';
                this.formRegion = addr.region ?? '';
                this.formRegionId = addr.region_id ? String(addr.region_id) : '';
                this.formPostcode = addr.postcode ?? '';
                this.formCountryId = addr.country_id ?? '';
                this.formDefaultBilling = this.isDefaultBilling(this.editIndex);
                this.formDefaultShipping = this.isDefaultShipping(this.editIndex);
            } else {
                this.resetForm();
            }
            this.openModal();
        },

        get canSave(): boolean {
            if (
                !this.formFirstname.trim() ||
                !this.formLastname.trim() ||
                !this.formStreet0.trim() ||
                !this.formCity.trim() ||
                !this.formCountryId ||
                !this.formTelephone.trim()
            ) {
                return false;
            }
            if (this.hasRegions && !this.currentRegions.some((r) => String(r.value) === this.formRegionId)) {
                return false;
            }
            return true;
        },

        /** A state belongs to one country, so it does not move along to another. */
        clearRegion(this: AddressesState): void {
            this.formRegion = '';
            this.formRegionId = '';
        },

        saveAddress(this: AddressesState): void {
            const previous = this.editIndex !== null ? this.addresses[this.editIndex] : undefined;
            const region = this.currentRegions.find((r) => String(r.value) === this.formRegionId);
            const addr: CustomerAddress = {
                id: previous?.id ?? null,
                newKey: previous ? previous.newKey : 'new_' + String(this.newCount++),
                changed: true,
                firstname: this.formFirstname,
                lastname: this.formLastname,
                company: this.formCompany,
                telephone: this.formTelephone,
                fax: this.formFax,
                // The dialog shows two lines, a shop can be set up with four.
                street: [this.formStreet0, this.formStreet1, ...streetLines(previous?.street).slice(2)],
                city: this.formCity,
                region: region ? region.label : this.formRegion,
                region_id: region ? this.formRegionId : '',
                postcode: this.formPostcode,
                country_id: this.formCountryId,
            };

            if (this.editIndex !== null) {
                this.addresses[this.editIndex] = addr;
            } else {
                this.addresses.push(addr);
            }

            const key = addressKey(addr);

            if (this.formDefaultBilling) {
                this.defaultBilling = key;
            } else if (this.defaultBilling === key) {
                this.defaultBilling = '';
            }
            if (this.formDefaultShipping) {
                this.defaultShipping = key;
            } else if (this.defaultShipping === key) {
                this.defaultShipping = '';
            }

            this.closeModal();
        },

        removeAddress(this: AddressesState, idx: number): void {
            const addr = this.addresses[idx];
            if (!addr) return;
            const key = addressKey(addr);
            if (this.defaultBilling === key) this.defaultBilling = '';
            if (this.defaultShipping === key) this.defaultShipping = '';
            if (addr.id) this.removedIds.push(key);
            this.addresses.splice(idx, 1);
        },

        setDefaultBilling(this: AddressesState, idx: number): void {
            const addr = this.addresses[idx];
            if (!addr) return;
            this.defaultBilling = addressKey(addr);
        },

        setDefaultShipping(this: AddressesState, idx: number): void {
            const addr = this.addresses[idx];
            if (!addr) return;
            this.defaultShipping = addressKey(addr);
        },

        isDefaultBilling(this: AddressesState, idx: number): boolean {
            const addr = this.addresses[idx];
            return addr !== undefined && this.defaultBilling === addressKey(addr);
        },

        isDefaultShipping(this: AddressesState, idx: number): boolean {
            const addr = this.addresses[idx];
            return addr !== undefined && this.defaultShipping === addressKey(addr);
        },

        formatStreet(_addr: CustomerAddress): string {
            const street = _addr.street ?? [];
            if (typeof street === 'string') return street;
            return street.filter((s) => s).join(', ');
        },

        countryLabel(this: AddressesState, countryId: string): string {
            const found = this.countries.find((c) => c.value === countryId);
            return found ? found.label : countryId;
        },

        serialize(this: AddressesState): SerializedPair[] {
            const pairs: SerializedPair[] = [];
            for (const addr of this.addresses) {
                if (!addr.changed) continue;
                const prefix = FIELD + '[changed][' + addressKey(addr) + ']';
                for (const key of POSTED_FIELDS) {
                    pairs.push({ name: prefix + '[' + key + ']', value: addr[key] ?? '' });
                }
                streetLines(addr.street).forEach((line) => {
                    pairs.push({ name: prefix + '[street][]', value: line });
                });
            }
            for (const id of this.removedIds) {
                pairs.push({ name: FIELD + '[removed][]', value: id });
            }
            if (this.defaultBilling !== storedBilling) {
                pairs.push({ name: FIELD + '[default_billing]', value: this.defaultBilling });
            }
            if (this.defaultShipping !== storedShipping) {
                pairs.push({ name: FIELD + '[default_shipping]', value: this.defaultShipping });
            }
            return pairs;
        },
    };

    return state;
}

function register(): void {
    window.Alpine.data('nebulaCustomerAddresses', (config: CustomerAddressesConfig) =>
        createCustomerAddresses(config),
    );
}

if (window.Alpine) {
    register();
} else {
    document.addEventListener('alpine:init', register);
}
