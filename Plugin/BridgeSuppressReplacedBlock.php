<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Plugin;

use Magento\Backend\Block\Widget;
use Magento\Framework\App\RequestInterface;
use Nebula\Form\Model\Form\RouteFormMap;
use Nebula\Form\Plugin\SuppressReplacedBlock;
use Nebula\ThemeSwitcher\Helper\Config;

/**
 * Replaces Nebula\Form\Plugin\SuppressReplacedBlock via preference.
 *
 * In legacy mode nothing takes the place of the blocks a form definition `replaces`, so they render
 * (Siteation/Nebula-Admin#436: the attribute edit page showed only its buttons).
 */
class BridgeSuppressReplacedBlock extends SuppressReplacedBlock
{
    public function __construct(
        RequestInterface $request,
        RouteFormMap $routeFormMap,
        private readonly Config $config
    ) {
        parent::__construct($request, $routeFormMap);
    }

    public function aroundToHtml(Widget $subject, callable $proceed): string
    {
        if (!$this->config->isNebulaActive()) {
            return (string) $proceed();
        }

        return parent::aroundToHtml($subject, $proceed);
    }
}
