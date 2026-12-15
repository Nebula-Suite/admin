<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Plugin;

use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Layout\ProcessorInterface;
use Magento\Framework\View\Layout\LayoutCacheKeyInterface;
use Nebula\Form\Model\Form\RouteFormMap;
use Nebula\Form\Plugin\InjectFormLayout;
use Nebula\ThemeSwitcher\Helper\Config;

/**
 * Replaces Nebula\Form\Plugin\InjectFormLayout via preference.
 *
 * In Nebula mode: identical to the original — injects Nebula JSON form layout
 * handles into matching admin pages.
 *
 * In legacy mode: returns early without injecting anything, so legacy form
 * blocks (UI components) are used instead.
 */
class BridgeInjectFormLayout extends InjectFormLayout
{
    /**
     * The parent gained `$layoutCacheKey` and this subclass did not follow, so
     * `parent::__construct()` was one argument short and `setup:di:compile` failed for the whole
     * install (Magento's ConstructorIntegrity validator checks forwarded arguments). Forwarded now.
     */
    public function __construct(
        Http $request,
        RouteFormMap $routeFormMap,
        LayoutCacheKeyInterface $layoutCacheKey,
        private readonly Config $config
    ) {
        parent::__construct($request, $routeFormMap, $layoutCacheKey);
    }

    public function afterLoad(
        ProcessorInterface $subject,
        ProcessorInterface $result
    ): ProcessorInterface {
        if (!$this->config->isNebulaActive()) {
            return $result;
        }

        return parent::afterLoad($subject, $result);
    }
}
