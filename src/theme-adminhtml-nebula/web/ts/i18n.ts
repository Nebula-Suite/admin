/**
 * `t()` — the TypeScript half of Nebula's translations.
 *
 * PHP and templates go through `__()`; the compiled bundles could not, so every
 * toast, confirm dialog and validation message shipped in English on every
 * locale. `Nebula\Component\ViewModel\Translations` emits the translated
 * strings as `window.NebulaI18n` before the bundle loads, and this looks them
 * up.
 *
 * The source string is the key, the way Magento's own `$.mage.__` works. A
 * missing entry therefore degrades to English rather than putting a raw key
 * like `grid.row_saved` on screen, and the call site reads as the sentence it
 * produces. The dictionary is empty on an en_US install, because a phrase that
 * translates to itself is dropped server-side.
 *
 * Placeholders are Magento's: `%1`, `%2`, … so a translator can reorder them.
 *
 *     t('Row saved.')
 *     t('Could not load %1.', folderName)
 *
 * A string only becomes translatable by also being listed in that ViewModel —
 * `i18n:collect-phrases` cannot see a `.ts` file. `TranslationsDriftTest` fails
 * when the two lists disagree, because the alternative failure is silent.
 */

export function t(text: string, ...args: (string | number)[]): string {
    const translated = window.NebulaI18n?.[text] ?? text;

    if (args.length === 0) {
        return translated;
    }

    return translated.replace(/%(\d+)/g, (match, index: string) => {
        const arg = args[Number(index) - 1];
        return arg === undefined ? match : String(arg);
    });
}
