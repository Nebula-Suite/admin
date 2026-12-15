<?php

declare(strict_types=1);

namespace Nebula\Component\Api\V1;

/**
 * Strings a module's admin JavaScript shows, translated server-side.
 *
 * Nebula's compiled bundles cannot call `__()`, so `ViewModel\Translations`
 * emits a dictionary as `window.NebulaI18n` before the bundles load and
 * `window.Nebula.t()` looks its argument up there. Until this interface
 * existed the dictionary was Nebula's own list and nothing else: a third-party
 * module could call `t()` but never add a string to it.
 *
 * Implement this, return `__()` calls, and bind the implementation into
 * `Translations`'s `providers` argument in your `di.xml`:
 *
 *     <type name="Nebula\Component\ViewModel\Translations">
 *         <arguments>
 *             <argument name="providers" xsi:type="array">
 *                 <item name="vendor_module" xsi:type="object">Vendor\Module\Model\JsPhrases</item>
 *             </argument>
 *         </arguments>
 *     </type>
 *
 * Return `__()` calls rather than strings on purpose: `bin/magento
 * i18n:collect-phrases` reads PHP for `__()` and never sees a `.ts` or `.js`
 * file, so the implementation is what puts your strings into the CSV. The
 * source string is the key (`window.Nebula.t('Note saved.')`), and a phrase
 * that translates to itself is dropped, so an en_US install ships no extra
 * bytes for it.
 */
interface JsPhrasesProviderInterface
{
    /**
     * @return array<int, \Magento\Framework\Phrase>
     */
    public function phrases(): array;
}
