<?php

declare(strict_types=1);

namespace Nebula\Form\Plugin;

use Magento\Backend\Block\Widget\Form\Container as LegacyFormContainer;
use Magento\Framework\App\RequestInterface;
use Nebula\Form\Model\Form\RouteFormMap;

/**
 * When a route is owned by a NebulaForm definition, suppress the legacy
 * Widget\Form\Container it replaces.
 *
 * InjectFormLayout removes the legacy block by name, which only works when the
 * controller names it. Some controllers add the form block anonymously
 * (e.g. Sitemap, Review: `_addContent(createBlock(Edit::class))`), so there is
 * no stable name to remove and the legacy form would render alongside the
 * Nebula form. This targets the legacy container base class directly: on a
 * matched route any legacy form container renders nothing, so only the injected
 * Nebula form remains. The Nebula form block is a different class
 * (Nebula\Form\Block\Form), so it is never affected.
 */
class SuppressLegacyForm
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly RouteFormMap $routeFormMap
    ) {
    }

    public function aroundToHtml(LegacyFormContainer $subject, callable $proceed): string
    {
        if ($this->routeFormMap->find($this->request->getFullActionName()) !== null) {
            return '';
        }

        return (string) $proceed();
    }
}
