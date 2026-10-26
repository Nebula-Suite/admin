<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Plugin;

use Magento\Framework\View\Layout\Element;
use Magento\Framework\View\Layout\Reader\Context;
use Magento\Framework\View\Layout\Reader\UiComponent;
use Nebula\Component\Model\Definition\Loader;
use Nebula\UiRemoval\Plugin\DisableUiComponentReader;
use Nebula\ThemeSwitcher\Helper\Config;

/**
 * Stands in for NebulaUiRemoval's reader plugin, by preference in `etc/adminhtml/di.xml`.
 *
 * In Nebula mode it *is* the original: it extends it and defers to it, so a `<uiComponent>` is
 * skipped only when Nebula ships a replacement definition for it, and every other one is read.
 * It used to carry its own copy, written against the original's older kill-all behaviour, and
 * skipped everything — every admin screen Nebula does not reimplement rendered an empty content
 * area, and the UI Bridge, a later plugin on the same method, never ran. Extending instead of
 * copying is what keeps the two from drifting apart again.
 *
 * In legacy mode core's reader runs for every component, replaced or not, so the stock admin
 * renders unchanged.
 */
class BridgeUiComponentReader extends DisableUiComponentReader
{
    /**
     * @param \Nebula\ThemeSwitcher\Helper\Config $config
     * @param \Nebula\Component\Model\Definition\Loader $loader
     */
    public function __construct(
        private readonly Config $config,
        Loader $loader
    ) {
        parent::__construct($loader);
    }

    /**
     * Skip a replaced component in Nebula mode; read every component in legacy mode.
     *
     * @param \Magento\Framework\View\Layout\Reader\UiComponent $subject
     * @param callable $proceed
     * @param \Magento\Framework\View\Layout\Reader\Context $readerContext
     * @param \Magento\Framework\View\Layout\Element $currentElement
     * @return \Magento\Framework\View\Layout\Reader\UiComponent
     */
    public function aroundInterpret(
        UiComponent $subject,
        callable $proceed,
        Context $readerContext,
        Element $currentElement
    ): UiComponent {
        if ($this->config->isNebulaActive()) {
            return parent::aroundInterpret($subject, $proceed, $readerContext, $currentElement);
        }

        $proceed($readerContext, $currentElement);

        return $subject;
    }
}
