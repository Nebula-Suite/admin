<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Plugin;

use Magento\Backend\Block\Widget\Form\Container as LegacyFormContainer;
use Magento\Framework\App\RequestInterface;
use Nebula\Form\Model\Form\RouteFormMap;
use Nebula\Form\Plugin\SuppressLegacyForm;
use Nebula\ThemeSwitcher\Helper\Config;

/**
 * Replaces Nebula\Form\Plugin\SuppressLegacyForm via preference.
 *
 * In legacy mode the Nebula form is not injected (see BridgeInjectFormLayout), so the legacy form
 * container has to render; blanking it left the page with no form at all.
 */
class BridgeSuppressLegacyForm extends SuppressLegacyForm
{
    public function __construct(
        RequestInterface $request,
        RouteFormMap $routeFormMap,
        private readonly Config $config
    ) {
        parent::__construct($request, $routeFormMap);
    }

    public function aroundToHtml(LegacyFormContainer $subject, callable $proceed): string
    {
        if (!$this->config->isNebulaActive()) {
            return (string) $proceed();
        }

        return parent::aroundToHtml($subject, $proceed);
    }
}
