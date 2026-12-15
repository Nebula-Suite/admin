<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Diagnostics;

use Magento\Framework\Module\Dir\Reader as DirReader;
use Magento\Framework\Module\ModuleListInterface;
use Throwable;

/**
 * Finds engine registries declared in an AREA `di.xml` — the one DI mistake
 * that silently discards other modules' registrations.
 *
 * Magento merges the `di.xml` files of one area deeply, but between areas a
 * type's argument declared in `etc/adminhtml/di.xml` REPLACES the merged
 * global declaration of that argument for adminhtml requests. The engine's
 * registries (field and column renderers, data providers, collections, option
 * sources, save handlers, reference resolvers, JS phrases) are array arguments
 * that every module contributes to, so one module declaring one of them in an
 * area file wipes every contribution made in `etc/di.xml` — including Nebula's
 * own. Measured 2026-09-13: a field type registered globally by the reference
 * extension module rendered as a text input because one core module declared
 * `fieldRenderers` under `etc/adminhtml/`.
 *
 * The repository pins its own modules with a unit test; this check is for the
 * install, where the offending module may be anyone's.
 *
 * This list is the contract, and a registry missing from it is unenforced. Five were: selection
 * sources, menu icons, widget choosers and widget container fallbacks were all declared in area
 * files here, merging only because no global declaration existed yet to be replaced. Add a
 * registry to this list in the commit that introduces it (#294).
 */
class AreaRegistryCheck
{
    /**
     * Registries a module may contribute to, and therefore must declare globally.
     *
     * @var list<string>
     */
    public const REGISTRIES = [
        'Nebula\\Component\\Model\\RendererPool',
        'Nebula\\Component\\Model\\Registry\\DataProviderRegistry',
        'Nebula\\Component\\Model\\Registry\\OptionSourceRegistry',
        'Nebula\\Component\\Model\\Registry\\FilterOptionSourceRegistry',
        'Nebula\\Component\\Model\\Registry\\SaveHandlerRegistry',
        'Nebula\\Component\\Model\\Registry\\ReferenceResolverRegistry',
        'Nebula\\Grid\\Model\\Registry\\CollectionRegistry',
        'Nebula\\Component\\ViewModel\\Translations',
        'Nebula\\Component\\Model\\Selection\\SelectionSourceRegistry',
        'Nebula\\Core\\Model\\Menu\\MenuIconRegistry',
        'Nebula\\Theme\\Model\\Registry\\WidgetChooserRegistry',
        'Nebula\\Theme\\Model\\Registry\\WidgetContainerFallbackRegistry',
    ];

    public function __construct(
        private readonly ModuleListInterface $moduleList,
        private readonly DirReader $dirReader
    ) {
    }

    /**
     * @return list<array{module: string, area: string, type: string}>
     */
    public function findings(): array
    {
        $findings = [];
        foreach ($this->moduleList->getNames() as $module) {
            try {
                $etc = $this->dirReader->getModuleDir('etc', $module);
            } catch (Throwable) {
                continue;
            }

            foreach (glob($etc . '/*/di.xml') ?: [] as $file) {
                $area = basename(dirname($file));
                $xml = (string) @file_get_contents($file);
                foreach (self::REGISTRIES as $type) {
                    if (str_contains($xml, '<type name="' . $type . '"')) {
                        $findings[] = ['module' => $module, 'area' => $area, 'type' => $type];
                    }
                }
            }
        }

        return $findings;
    }
}
