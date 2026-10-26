import { afterEach, describe, expect, it } from 'vitest';
import { t } from '../i18n';

function setDictionary(dict: Record<string, string> | undefined): void {
    const w = window as unknown as { NebulaI18n?: Record<string, string> };
    if (dict === undefined) {
        delete w.NebulaI18n;
        return;
    }
    w.NebulaI18n = dict;
}

describe('t', () => {
    afterEach(() => setDictionary(undefined));

    it('falls back to the source string when no dictionary is present', () => {
        // The en_US case, and the case where the block failed to render: the
        // admin sees English, never a raw key.
        expect(t('Row saved.')).toBe('Row saved.');
    });

    it('falls back to the source string when the key is missing', () => {
        setDictionary({ 'Something went wrong.': 'Es ist ein Fehler aufgetreten.' });

        expect(t('Row saved.')).toBe('Row saved.');
    });

    it('returns the translation when there is one', () => {
        setDictionary({ 'Row saved.': 'Zeile gespeichert.' });

        expect(t('Row saved.')).toBe('Zeile gespeichert.');
    });

    it('substitutes %1-style placeholders', () => {
        expect(t('%1 errors found. Please fix before saving.', 3)).toBe(
            '3 errors found. Please fix before saving.',
        );
    });

    it('lets a translation reorder its placeholders', () => {
        // The reason placeholders are numbered rather than positional: word
        // order is not the same in every language.
        setDictionary({ 'Moved %1 to %2.': '%2 erhielt %1.' });

        expect(t('Moved %1 to %2.', 'Bags', 'Gear')).toBe('Gear erhielt Bags.');
    });

    it('leaves a placeholder alone when no argument was passed for it', () => {
        expect(t('%1 of %2', 4)).toBe('4 of %2');
    });

    it('does not treat a bare percentage as a placeholder', () => {
        expect(t('Reduced by 20% today')).toBe('Reduced by 20% today');
    });
});
