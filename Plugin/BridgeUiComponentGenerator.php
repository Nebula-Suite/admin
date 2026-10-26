<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Plugin;

use Magento\Framework\View\Layout\Generator\Context as GeneratorContext;
use Magento\Framework\View\Layout\Generator\UiComponent;
use Magento\Framework\View\Layout\Reader\Context as ReaderContext;
use Nebula\Component\Model\Definition\Loader;
use Nebula\UiRemoval\Plugin\DisableUiComponentGenerator;
use Nebula\ThemeSwitcher\Helper\Config;

/**
 * Stands in for NebulaUiRemoval's generator plugin, by preference in `etc/adminhtml/di.xml`.
 *
 * In Nebula mode it *is* the original: it extends it and defers to it, so a scheduled UI Component
 * is dropped only when Nebula ships a replacement definition for it. It used to carry its own copy
 * of that logic. Its sibling, the reader plugin, carried a copy too and stopped agreeing with the
 * original when the original became selective, which emptied every admin screen Nebula does not
 * reimplement for a month. Extending rather than copying is what keeps the two from drifting.
 *
 * In legacy mode nothing is dropped and the stock admin renders unchanged.
 */
class BridgeUiComponentGenerator extends DisableUiComponentGenerator
{
    /**
     * @param \Nebula\Component\Model\Definition\Loader $loader
     * @param \Nebula\ThemeSwitcher\Helper\Config $config
     */
    public function __construct(
        Loader $loader,
        private readonly Config $config
    ) {
        parent::__construct($loader);
    }

    /**
     * Drop a replaced component in Nebula mode; schedule every component in legacy mode.
     *
     * @param \Magento\Framework\View\Layout\Generator\UiComponent $subject
     * @param callable $proceed
     * @param \Magento\Framework\View\Layout\Reader\Context $readerContext
     * @param \Magento\Framework\View\Layout\Generator\Context $generatorContext
     * @return \Magento\Framework\View\Layout\Generator\UiComponent
     */
    public function aroundProcess(
        UiComponent $subject,
        callable $proceed,
        ReaderContext $readerContext,
        GeneratorContext $generatorContext
    ): UiComponent {
        if ($this->config->isNebulaActive()) {
            return parent::aroundProcess($subject, $proceed, $readerContext, $generatorContext);
        }

        return $proceed($readerContext, $generatorContext);
    }
}
