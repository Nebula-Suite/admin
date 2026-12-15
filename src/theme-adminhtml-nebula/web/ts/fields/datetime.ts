/**
 * nebulaField_datetime — native datetime-local picker that serializes to the
 * admin locale's medium date/time string (e.g. "Jul 15, 2026, 9:30:00 AM"), so
 * Magento's stock date parsers (IntlDateFormatter / convertLocalizedDateToUtc)
 * accept the posted value. The wall-clock value is preserved, so the store
 * timezone conversion on save stays correct.
 *
 * `postFormat: 'short'` posts the numeric date with a four-digit year and a
 * short time ("9/30/2026, 10:30 AM") for consumers that parse the locale's
 * SHORT pattern, such as Timezone::date(). The four-digit year keeps a lenient
 * SHORT parse from pivoting the century.
 */

import { createBaseField, isWithheld } from './base';
import type { NebulaFieldConfig, NebulaFieldBase, SerializedPair } from '../types';

export function registerDatetimeField(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('nebulaField_datetime', (config: NebulaFieldConfig = {}) => {
            const base = createBaseField(config);
            const locale = typeof config.locale === 'string' && config.locale ? config.locale : 'en-US';
            const options: Intl.DateTimeFormatOptions = config.postFormat === 'short'
                ? { year: 'numeric', month: 'numeric', day: 'numeric', hour: 'numeric', minute: '2-digit' }
                : { dateStyle: 'medium', timeStyle: 'medium' };

            return {
                ...base,
                serialize(this: NebulaFieldBase): SerializedPair[] {
                    if (!this.fieldName || isWithheld(this)) {
                        return [];
                    }
                    const raw = this.value;
                    if (raw === null || raw === undefined || raw === '') {
                        return [{ name: this.fieldName, value: '' }];
                    }
                    const parsed = new Date(String(raw));
                    if (Number.isNaN(parsed.getTime())) {
                        return [{ name: this.fieldName, value: String(raw) }];
                    }
                    const formatted = new Intl.DateTimeFormat(locale, options).format(parsed);
                    if (config.postFormat === 'short') {
                        // ICU puts a narrow no-break space before AM/PM; the SHORT parse wants a plain one.
                        return [{ name: this.fieldName, value: formatted.replace(/\u202f/g, ' ') }];
                    }

                    return [{ name: this.fieldName, value: formatted }];
                },
            };
        });
    });
}
