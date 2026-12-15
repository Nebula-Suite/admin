<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Theme\Model\ResourceModel\Theme\CollectionFactory;
use Nebula\Core\Model\Theme\AdminThemeResolver;
use Nebula\Core\Model\Theme\ThemeLineage;
use Throwable;

/**
 * The admin themes a merchant may pick: Nebula/backend and anything inheriting
 * from it.
 *
 * A select rather than a text field on purpose — the resolver refuses an
 * unrelated theme anyway, and silently falling back to the packaged theme after
 * someone typed a path reads as "the setting does nothing". Offering only the
 * themes that will actually be honoured makes the rule visible before the save.
 */
class AdminTheme implements OptionSourceInterface
{
    private const AREA = 'adminhtml';

    public function __construct(
        private readonly CollectionFactory $themeCollectionFactory,
        private readonly ThemeLineage $lineage
    ) {
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        $options = [
            ['value' => AdminThemeResolver::DEFAULT_PATH, 'label' => (string) __('Nebula (packaged)')],
        ];

        try {
            $collection = $this->themeCollectionFactory->create();
            $collection->addFieldToFilter('area', self::AREA);

            foreach ($collection as $theme) {
                if (!$theme instanceof ThemeInterface) {
                    continue;
                }

                // Derive the path from getFullPath() (on the interface) rather than
                // getThemePath() (a data getter on the concrete model), so this stays
                // true for any ThemeInterface implementation.
                $fullPath = (string) $theme->getFullPath();
                $prefix = self::AREA . '/';
                if (!str_starts_with($fullPath, $prefix)) {
                    continue;
                }

                $path = substr($fullPath, strlen($prefix));
                if ($path === '' || $path === AdminThemeResolver::DEFAULT_PATH) {
                    continue;
                }

                if ($this->lineage->descendsFromNebula($theme)) {
                    $options[] = ['value' => $path, 'label' => $path];
                }
            }
        } catch (Throwable $e) {
            // The config page must render even when the theme table cannot be read;
            // the packaged theme above is always a valid choice.
            return $options;
        }

        return $options;
    }
}
