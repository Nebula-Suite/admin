/**
 * `nebulaDownloadableLinks` — the Downloadable Information section of the product form.
 *
 * Posts Magento's own contract, the one `Helper\Plugin\Downloadable` reads:
 * `downloadable[link][n][...]`, `downloadable[sample][n][...]` and the three product
 * attributes the section owns. An untouched section has to post back exactly what is
 * stored, so a row keeps its stored sort order until the merchant reorders, and a
 * stored file travels as `status: old` whether or not it is still on disk.
 */

import type { SortableEvent } from 'sortablejs';
import type { NebulaModelStore } from '../../models';
import type { SerializedPair } from '../../types';
import { errorsFirst, fill, followForm, readFormValues, type Problem } from './summary-rail';

export interface DownloadableFile {
    file: string;
    name: string;
    size: number;
    status: 'old' | 'new';
    url: string;
    missing: boolean;
}

export type ResourceType = 'file' | 'url';

export interface LinkRow {
    uid: number;
    link_id: string;
    title: string;
    price: string;
    number_of_downloads: number | string;
    is_unlimited: boolean;
    is_shareable: string;
    type: ResourceType;
    link_url: string;
    file: DownloadableFile | null;
    sample_type: ResourceType;
    sample_url: string;
    sample_file: DownloadableFile | null;
    sort_order: number;
    use_default_title: boolean;
    use_default_price: boolean;
    uploading: boolean;
    errors: Record<string, string>;
}

export interface SampleRow {
    uid: number;
    sample_id: string;
    title: string;
    type: ResourceType;
    sample_url: string;
    file: DownloadableFile | null;
    sort_order: number;
    use_default_title: boolean;
    uploading: boolean;
    errors: Record<string, string>;
}

/** Row shape the ViewModel emits; the component adds its own UI state on top. */
type StoredLink = Partial<Omit<LinkRow, 'uid' | 'uploading' | 'errors' | 'is_unlimited'>>;
type StoredSample = Partial<Omit<SampleRow, 'uid' | 'uploading' | 'errors'>>;

export interface DownloadableConfig {
    isDownloadable?: boolean;
    hasWeight?: boolean;
    currencySymbol?: string;
    /** The stored product price, which stands while the price field posts nothing. */
    basePrice?: number;
    links?: StoredLink[];
    samples?: StoredSample[];
    linksTitle?: string;
    samplesTitle?: string;
    linksPurchasedSeparately?: boolean;
    isStoreView?: boolean;
    priceIsWebsiteScoped?: boolean;
    defaultDownloads?: number;
    shareableByConfig?: boolean;
    domains?: string[];
    uploadUrl: string;
    formKey: string;
}

/** Upload endpoint field names, which are also its `type` parameter. */
export type UploadKind = 'links' | 'link_samples' | 'samples';

interface UploadResponse {
    file?: string;
    name?: string;
    size?: number;
    error?: string;
}

const SECTION_MARKER = 'downloadable';

/** `x-for` keys; a row's index is not its identity once rows can be dragged. */
let nextUid = 0;

/**
 * @param {unknown} value
 * @returns {string}
 */
function text(value: unknown): string {
    return value === undefined || value === null ? '' : String(value);
}

/**
 * @param {unknown} value
 * @returns {ResourceType}
 */
function resourceType(value: unknown): ResourceType {
    return value === 'url' ? 'url' : 'file';
}

/**
 * @param {StoredLink} stored
 * @returns {LinkRow}
 */
export function linkRow(stored: StoredLink): LinkRow {
    const downloads = Number(stored.number_of_downloads ?? 0);
    return {
        uid: ++nextUid,
        link_id: text(stored.link_id),
        title: text(stored.title),
        price: text(stored.price ?? '0.00'),
        number_of_downloads: downloads,
        is_unlimited: downloads === 0,
        is_shareable: text(stored.is_shareable ?? '2'),
        type: resourceType(stored.type),
        link_url: text(stored.link_url),
        file: stored.file ?? null,
        sample_type: resourceType(stored.sample_type),
        sample_url: text(stored.sample_url),
        sample_file: stored.sample_file ?? null,
        sort_order: Number(stored.sort_order ?? 0),
        use_default_title: Boolean(stored.use_default_title),
        use_default_price: Boolean(stored.use_default_price),
        uploading: false,
        errors: {},
    };
}

/**
 * @param {StoredSample} stored
 * @returns {SampleRow}
 */
export function sampleRow(stored: StoredSample): SampleRow {
    return {
        uid: ++nextUid,
        sample_id: text(stored.sample_id),
        title: text(stored.title),
        type: resourceType(stored.type),
        sample_url: text(stored.sample_url),
        file: stored.file ?? null,
        sort_order: Number(stored.sort_order ?? 0),
        use_default_title: Boolean(stored.use_default_title),
        uploading: false,
        errors: {},
    };
}

/**
 * Push one file entry in the shape `Helper\File::moveFileFromTmp()` reads.
 *
 * @param {SerializedPair[]} pairs
 * @param {string} prefix
 * @param {DownloadableFile} file
 */
function pushFile(pairs: SerializedPair[], prefix: string, file: DownloadableFile): void {
    pairs.push({ name: prefix + '[0][file]', value: file.file });
    pairs.push({ name: prefix + '[0][name]', value: file.name });
    pairs.push({ name: prefix + '[0][size]', value: file.size });
    pairs.push({ name: prefix + '[0][status]', value: file.status });
}

/**
 * @param {{ sort_order: number }[]} rows
 * @returns {number} A sort order after every existing row; stored orders can have gaps, so a count would sort first.
 */
function nextSortOrder(rows: { sort_order: number }[]): number {
    return rows.reduce((max, row) => Math.max(max, row.sort_order), 0) + 1;
}

/**
 * @param {string} url
 * @returns {string} Lower-cased host, or '' when the value is not an absolute http(s) URL.
 */
export function urlHost(url: string): string {
    try {
        const parsed = new URL(url);
        return parsed.protocol === 'http:' || parsed.protocol === 'https:' ? parsed.hostname.toLowerCase() : '';
    } catch {
        return '';
    }
}

/**
 * @param {DownloadableConfig} config
 */
export function createDownloadableLinks(config: DownloadableConfig) {
    const t = (s: string): string => window.Nebula?.t?.(s) ?? s;

    return {
        downloadable: config.isDownloadable ?? true,
        storedHasWeight: config.hasWeight ?? false,
        currencySymbol: config.currencySymbol ?? '',
        basePrice: config.basePrice ?? 0,
        links: (config.links ?? []).map(linkRow),
        samples: (config.samples ?? []).map(sampleRow),
        linksTitle: config.linksTitle ?? '',
        samplesTitle: config.samplesTitle ?? '',
        linksPurchasedSeparately: config.linksPurchasedSeparately ?? true,
        isStoreView: config.isStoreView ?? false,
        priceIsWebsiteScoped: config.priceIsWebsiteScoped ?? false,
        defaultDownloads: config.defaultDownloads ?? 0,
        shareableByConfig: config.shareableByConfig ?? false,
        domains: (config.domains ?? []).map((d) => d.toLowerCase()),
        uploadUrl: config.uploadUrl,
        formKey: config.formKey,
        linksReordered: false,
        samplesReordered: false,
        _sortables: [] as Array<{ destroy(): void }>,

        init(): void {
            const models = window.Alpine.store('nebulaModels') as NebulaModelStore | undefined;
            models?.register('section:downloadableLinks', this);
            this._initSortables();
            this.readPriceFields();
            followForm((this as unknown as { $root?: HTMLElement }).$root, () => this.readPriceFields());
        },

        destroy(): void {
            const models = window.Alpine.store('nebulaModels') as NebulaModelStore | undefined;
            models?.unregister('section:downloadableLinks');
            this._sortables.forEach((s) => s.destroy());
            this._sortables = [];
        },

        /** Emptied rows mean no rows (see picker-absence-is-the-empty-case.md); the marker says so. */
        serialize(): SerializedPair[] {
            if (!this.active) {
                // Stored rows stay stored; core's type transition makes the product simple or virtual.
                return [
                    { name: 'nebula_sections[]', value: SECTION_MARKER },
                    { name: 'product[is_downloadable]', value: '0' },
                ];
            }

            const pairs: SerializedPair[] = [
                { name: 'nebula_sections[]', value: SECTION_MARKER },
                { name: 'product[is_downloadable]', value: '1' },
                { name: 'product[links_title]', value: this.linksTitle },
                { name: 'product[samples_title]', value: this.samplesTitle },
                { name: 'product[links_purchased_separately]', value: this.linksPurchasedSeparately ? '1' : '0' },
            ];

            this.links.forEach((link, i) => {
                const p = 'downloadable[link][' + String(i) + ']';
                if (link.link_id !== '') pairs.push({ name: p + '[link_id]', value: link.link_id });
                pairs.push({ name: p + '[title]', value: link.title });
                pairs.push({ name: p + '[price]', value: link.price === '' ? '0' : link.price });
                pairs.push({ name: p + '[number_of_downloads]', value: link.is_unlimited ? 0 : link.number_of_downloads });
                pairs.push({ name: p + '[is_unlimited]', value: link.is_unlimited ? '1' : '0' });
                pairs.push({ name: p + '[is_shareable]', value: link.is_shareable });
                pairs.push({ name: p + '[type]', value: link.type });
                if (link.type === 'url') {
                    pairs.push({ name: p + '[link_url]', value: link.link_url });
                } else if (link.file) {
                    pushFile(pairs, p + '[file]', link.file);
                }
                if (link.sample_type === 'url' && link.sample_url !== '') {
                    pairs.push({ name: p + '[sample][type]', value: 'url' });
                    pairs.push({ name: p + '[sample][url]', value: link.sample_url });
                } else if (link.sample_type === 'file' && link.sample_file) {
                    pairs.push({ name: p + '[sample][type]', value: 'file' });
                    pushFile(pairs, p + '[sample][file]', link.sample_file);
                }
                pairs.push({ name: p + '[sort_order]', value: this.linksReordered ? i + 1 : link.sort_order });
                if (this.isStoreView) {
                    pairs.push({ name: p + '[use_default_title]', value: link.use_default_title ? '1' : '0' });
                    if (this.priceIsWebsiteScoped) {
                        pairs.push({ name: p + '[use_default_price]', value: link.use_default_price ? '1' : '0' });
                    }
                }
            });

            this.samples.forEach((sample, i) => {
                const p = 'downloadable[sample][' + String(i) + ']';
                if (sample.sample_id !== '') pairs.push({ name: p + '[sample_id]', value: sample.sample_id });
                pairs.push({ name: p + '[title]', value: sample.title });
                pairs.push({ name: p + '[type]', value: sample.type });
                if (sample.type === 'url') {
                    pairs.push({ name: p + '[sample_url]', value: sample.sample_url });
                } else if (sample.file) {
                    pushFile(pairs, p + '[file]', sample.file);
                }
                pairs.push({ name: p + '[sort_order]', value: this.samplesReordered ? i + 1 : sample.sort_order });
                if (this.isStoreView) {
                    pairs.push({ name: p + '[use_default_title]', value: sample.use_default_title ? '1' : '0' });
                }
            });

            return pairs;
        },

        /**
         * Mirrors the checks `Link\ContentValidator` and the builders run on save, so the
         * merchant hears about them beside the row instead of as one message at the top.
         *
         * @param {LinkRow} link
         * @returns {Record<string, string>} each problem in words, keyed by the field it belongs to
         */
        linkErrors(link: LinkRow): Record<string, string> {
            const errors: Record<string, string> = {};
            if (link.title.trim() === '' && !(this.isStoreView && link.use_default_title)) {
                errors['title'] = t('Enter a title for this link.');
            }
            const price = Number(link.price === '' ? '0' : link.price);
            if (!Number.isFinite(price) || price < 0) {
                errors['price'] = t('Price must be zero or more.');
            }
            const downloads = Number(link.number_of_downloads);
            if (!link.is_unlimited && (!Number.isInteger(downloads) || downloads < 0)) {
                errors['number_of_downloads'] = t('Max downloads must be a whole number, zero or more.');
            }
            const linkError = this.resourceError(link.type, link.link_url, link.file, true);
            if (linkError !== '') errors['link'] = linkError;
            const sampleError = this.resourceError(link.sample_type, link.sample_url, link.sample_file, false);
            if (sampleError !== '') errors['sample'] = sampleError;
            return errors;
        },

        /**
         * @param {SampleRow} sample
         * @returns {Record<string, string>} each problem in words, keyed by the field it belongs to
         */
        sampleErrors(sample: SampleRow): Record<string, string> {
            const errors: Record<string, string> = {};
            if (sample.title.trim() === '' && !(this.isStoreView && sample.use_default_title)) {
                errors['title'] = t('Enter a title for this sample.');
            }
            const error = this.resourceError(sample.type, sample.sample_url, sample.file, true);
            if (error !== '') errors['sample'] = error;
            return errors;
        },

        /**
         * Puts each row's errors beside it, and refuses the save while any row has one.
         *
         * @returns {boolean}
         */
        validate(): boolean {
            if (!this.active) return true;

            let valid = true;
            this.links.forEach((link) => {
                link.errors = this.linkErrors(link);
                if (Object.keys(link.errors).length > 0) valid = false;
            });
            this.samples.forEach((sample) => {
                sample.errors = this.sampleErrors(sample);
                if (Object.keys(sample.errors).length > 0) valid = false;
            });

            if (!valid) {
                window.nebulaToast?.('error', t('Some downloadable links or samples need attention.'));
            }

            return valid;
        },

        /**
         * The rail's list: the save checks as errors, named by row, then what saves but is
         * probably not meant. Computed live, where the row messages wait for a save.
         *
         * @returns {Problem[]} errors first
         */
        get problems(): Problem[] {
            if (!this.active) return [];

            const found: Problem[] = [];
            const named = (name: string, errors: Record<string, string>): void => {
                Object.values(errors).forEach((text) => found.push({ level: 'error', text: fill(t('%1: %2'), name, text) }));
            };
            const missing = (name: string, file: DownloadableFile | null): void => {
                if (file?.missing) found.push({ level: 'warning', text: fill(t('%1: the stored file is missing from disk.'), name) });
            };

            this.links.forEach((link, i) => {
                const name = link.title.trim() || fill(t('Link %1'), i + 1);
                named(name, this.linkErrors(link));
                if (link.type === 'file') missing(name, link.file);
                if (link.sample_type === 'file') missing(name, link.sample_file);
                if (this.linksPurchasedSeparately && Number(link.price || 0) === 0) {
                    found.push({ level: 'warning', text: fill(t('%1 is free while links are sold separately.'), name) });
                }
            });
            this.samples.forEach((sample, i) => {
                const name = sample.title.trim() || fill(t('Sample %1'), i + 1);
                named(name, this.sampleErrors(sample));
                if (sample.type === 'file') missing(name, sample.file);
            });

            const priced = this.links.filter((link) => Number(link.price || 0) !== 0).length;
            if (!this.linksPurchasedSeparately && priced > 0) {
                found.push({
                    level: 'warning',
                    text: fill(priced === 1
                        ? t('%1 link has a price, but links are not sold separately, so customers pay the product price only.')
                        : t('%1 links have a price, but links are not sold separately, so customers pay the product price only.'), priced),
                });
            }

            this.duplicateTitles(this.links).forEach((title) => {
                found.push({ level: 'warning', text: fill(t('Two or more links are called "%1".'), title) });
            });
            this.duplicateTitles(this.samples).forEach((title) => {
                found.push({ level: 'warning', text: fill(t('Two or more samples are called "%1".'), title) });
            });

            return errorsFirst(found);
        },

        /**
         * @param {Array<{ title: string }>} rows
         * @returns {string[]} each title used more than once, ignoring case and spaces, as first written
         */
        duplicateTitles(rows: Array<{ title: string }>): string[] {
            const seen = new Map<string, { title: string; count: number }>();
            rows.forEach((row) => {
                const key = row.title.trim().toLowerCase();
                if (key === '') return;
                const entry = seen.get(key);
                if (entry) entry.count++;
                else seen.set(key, { title: row.title.trim(), count: 1 });
            });
            return [...seen.values()].filter((e) => e.count > 1).map((e) => e.title);
        },

        /**
         * Core refuses a cart add without a link while links are sold separately, so the
         * cheapest link is part of the lowest price. Otherwise the links come with the product.
         *
         * @returns {{ min: number, max: number }}
         */
        get priceRange(): { min: number; max: number } {
            const prices = this.links.map((link) => Math.max(0, Number(link.price) || 0));
            if (!this.linksPurchasedSeparately || prices.length === 0) {
                return { min: this.basePrice, max: this.basePrice };
            }
            return {
                min: this.basePrice + Math.min(...prices),
                max: this.basePrice + prices.reduce((a, b) => a + b, 0),
            };
        },

        /** The product price lives in another section; a field that posts nothing leaves the rendered price. */
        readPriceFields(): void {
            const price = readFormValues(this, ['product[price]'])['product[price]'];
            if (price !== undefined) this.basePrice = parseFloat(price) || 0;
        },

        /**
         * @param {number} amount a price in the base currency
         * @returns {string}
         */
        money(amount: number): string {
            return this.currencySymbol + amount.toFixed(2);
        },

        /**
         * @param {ResourceType} type
         * @param {string} url
         * @param {DownloadableFile|null} file
         * @param {boolean} required
         * @returns {string} The problem in words, or ''.
         */
        resourceError(type: ResourceType, url: string, file: DownloadableFile | null, required: boolean): string {
            if (type === 'url') {
                if (url.trim() === '') return required ? t('Enter a URL.') : '';
                const host = urlHost(url.trim());
                if (host === '') return t('Enter a full URL starting with http:// or https://.');
                if (!this.domains.includes(host)) {
                    return t('The domain %1 is not on the list of allowed download domains. Add it with bin/magento downloadable:domains:add.')
                        .replace('%1', host);
                }
                return '';
            }
            if (!file) return required ? t('Upload a file.') : '';
            return '';
        },

        /**
         * Core disables its switch while the product has weight: its type transition only keeps a
         * product downloadable when it has none. The weight field is the live answer.
         *
         * @returns {boolean}
         */
        get weightBlocks(): boolean {
            const models = window.Alpine?.store('nebulaModels') as NebulaModelStore | undefined;
            const weight = models?.get('section:weight') as { hasWeight?: boolean } | null | undefined;
            return weight ? Boolean(weight.hasWeight) : this.storedHasWeight;
        },

        get active(): boolean {
            return this.downloadable && !this.weightBlocks;
        },

        get willBecomeVirtual(): boolean {
            return this.active && this.links.length === 0 && this.samples.length === 0;
        },

        get priceEditable(): boolean {
            return this.linksPurchasedSeparately;
        },

        addLink(): void {
            this.links.push(linkRow({
                number_of_downloads: this.defaultDownloads,
                sort_order: nextSortOrder(this.links),
                is_shareable: '2',
            }));
            if (this.defaultDownloads === 0) {
                const added = this.links[this.links.length - 1];
                if (added) added.is_unlimited = true;
            }
        },

        addSample(): void {
            this.samples.push(sampleRow({ sort_order: nextSortOrder(this.samples) }));
        },

        /**
         * A row that exists on the record is only gone after Save, so the question is asked for
         * those alone; a row added a moment ago undoes itself by not saving.
         *
         * @param {'links'|'samples'} list
         * @param {number} index
         */
        async removeRow(list: 'links' | 'samples', index: number): Promise<void> {
            const rows = list === 'links' ? this.links : this.samples;
            const row = rows[index];
            if (!row) return;
            const stored = 'link_id' in row ? row.link_id !== '' : row.sample_id !== '';
            if (stored && window.Nebula?.confirm) {
                const ok = await window.Nebula.confirm({
                    title: list === 'links' ? t('Remove this link?') : t('Remove this sample?'),
                    message: t('It is deleted when you save the product. Customers who already bought it keep their copy.'),
                    confirmText: t('Remove'),
                    danger: true,
                });
                if (!ok) return;
            }
            rows.splice(index, 1);
        },

        /**
         * @param {'links'|'samples'} list
         * @param {number} from
         * @param {number} to
         */
        moveRow(list: 'links' | 'samples', from: number, to: number): void {
            const rows: Array<LinkRow | SampleRow> = list === 'links' ? this.links : this.samples;
            if (from === to || to < 0 || to >= rows.length || !rows[from]) return;
            const [moved] = rows.splice(from, 1);
            rows.splice(to, 0, moved as LinkRow & SampleRow);
            if (list === 'links') this.linksReordered = true;
            else this.samplesReordered = true;
        },

        /**
         * @param {Event} event
         * @param {LinkRow|SampleRow} row
         * @param {'link'|'sample'} slot Which of the row's two files the input feeds.
         * @param {UploadKind} kind
         */
        async onFileChosen(event: Event, row: LinkRow | SampleRow, slot: 'link' | 'sample', kind: UploadKind): Promise<void> {
            const input = event.target as HTMLInputElement;
            const file = input.files?.[0];
            input.value = '';
            if (!file) return;

            row.uploading = true;
            const errorKey = slot === 'link' ? 'link' : 'sample';
            const uploaded = await this.upload(file, kind);
            row.uploading = false;

            if (typeof uploaded === 'string') {
                row.errors = { ...row.errors, [errorKey]: uploaded };
                return;
            }
            const { [errorKey]: _dropped, ...rest } = row.errors;
            row.errors = rest;
            if ('link_id' in row && slot === 'link') row.file = uploaded;
            else if ('link_id' in row) row.sample_file = uploaded;
            else row.file = uploaded;
        },

        /**
         * @param {File} file
         * @param {UploadKind} kind
         * @returns {Promise<DownloadableFile|string>} The new file, or the error in words.
         */
        async upload(file: File, kind: UploadKind): Promise<DownloadableFile | string> {
            const body = new FormData();
            body.append(kind, file);
            body.append('form_key', this.formKey);
            const url = this.uploadUrl + (this.uploadUrl.includes('?') ? '&' : '?') + 'type=' + kind;

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    body,
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!response.ok) return t('The upload failed (HTTP %1).').replace('%1', String(response.status));
                const result = await response.json() as UploadResponse;
                if (result.error || !result.file) return result.error || t('The upload failed.');
                return {
                    file: result.file,
                    name: result.name ?? file.name,
                    size: result.size ?? file.size,
                    status: 'new',
                    url: '',
                    missing: false,
                };
            } catch {
                return t('The upload failed. Check your connection and try again.');
            }
        },

        /**
         * @param {number} bytes
         * @returns {string}
         */
        formatSize(bytes: number): string {
            if (bytes >= 1048576) return (bytes / 1048576).toFixed(1) + ' MB';
            if (bytes >= 1024) return Math.round(bytes / 1024) + ' KB';
            return String(bytes) + ' B';
        },

        /**
         * Sortable moves DOM nodes that Alpine's `x-for` owns, so the move is put back and
         * replayed on the array, which then re-renders the list in the new order.
         */
        _initSortables(): void {
            const Sortable = window.Sortable;
            const root = (this as unknown as { $root?: HTMLElement }).$root;
            if (!Sortable || !root) return;

            root.querySelectorAll<HTMLElement>('[data-downloadable-sort]').forEach((container) => {
                const list = container.dataset['downloadableSort'] === 'samples' ? 'samples' : 'links';
                let restoreBefore: Node | null = null;
                this._sortables.push(Sortable.create(container, {
                    handle: '[data-drag-handle]',
                    draggable: '[data-sort-row]',
                    animation: 150,
                    ghostClass: 'opacity-40',
                    onStart: (evt: SortableEvent) => {
                        restoreBefore = evt.item.nextSibling;
                    },
                    onEnd: (evt: SortableEvent) => {
                        const from = evt.oldDraggableIndex ?? 0;
                        const to = evt.newDraggableIndex ?? 0;
                        evt.from.insertBefore(evt.item, restoreBefore);
                        this.moveRow(list, from, to);
                    },
                }));
            });
        },
    };
}

export function registerDownloadableLinks(): void {
    const install = (): void => {
        window.Alpine?.data('nebulaDownloadableLinks', createDownloadableLinks);
    };

    if (window.Alpine) {
        install();
    } else {
        document.addEventListener('alpine:init', install);
    }
}
