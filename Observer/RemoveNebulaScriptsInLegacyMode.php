<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\Layout;
use Nebula\ThemeSwitcher\Helper\Config;

/**
 * Removes Nebula-specific script and CSS blocks from the layout when a legacy
 * admin theme is active. These blocks are registered via module-level default.xml
 * files and load JS/CSS via getViewFileUrl(), which resolves under the active
 * theme's static path — causing 404s when the active theme is not Nebula.
 */
class RemoveNebulaScriptsInLegacyMode implements ObserverInterface
{
    private const NEBULA_SCRIPT_BLOCKS = [
        'nebula.vendor.sortable',
        'nebula.vendor.chart',
        'nebula.component.scripts',
        'nebula.directive.scripts',
        'nebula.form.scripts',
        'nebula.grid.scripts',
        'nebula.media.scripts',
        'nebula.quill.scripts',
    ];

    public function __construct(
        private readonly Config $config
    ) {}

    public function execute(Observer $observer): void
    {
        if ($this->config->isNebulaActive()) {
            return;
        }

        // `getData()` answers mixed, so the guard has to be a type check rather than a falsiness
        // one. It used to carry a `@var Layout` annotation instead, which asserted a non-null
        // Layout and so made the `if (!$layout)` below it dead: PHPStan reported the guard as
        // always false, and a non-Layout in that slot would have fatalled on `hasElement()`.
        $layout = $observer->getData('layout');
        if (!$layout instanceof Layout) {
            return;
        }

        foreach (self::NEBULA_SCRIPT_BLOCKS as $blockName) {
            if ($layout->hasElement($blockName)) {
                $layout->unsetElement($blockName);
            }
        }
    }
}
