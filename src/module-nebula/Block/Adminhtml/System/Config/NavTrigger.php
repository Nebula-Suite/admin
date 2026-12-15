<?php

declare(strict_types=1);

namespace Nebula\Core\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Nebula\Core\Model\Config\Source\ConfigNavPosition;
use Nebula\Core\Model\Config\Theme;

/**
 * The Configuration page's section-menu placement, and the button that opens it
 * when the menu is a toolbar dropdown.
 *
 * This block is the one place the placement is read, and it publishes it twice
 * for two consumers that cannot share:
 *
 * - a body class, for CSS. The menu itself is rendered by core's Tabs block
 *   inside the left column, and the placement has to reach both that column and
 *   the two-column container above it, neither of which this block contains.
 * - `data-nebula-config-nav-mode` on its own root, for the Alpine store, which
 *   needs the placement to know whether Escape and an outside click should
 *   close the menu (a dropdown) or whether the state is a persisted preference
 *   (a rail). It reads the attribute rather than the class, because a styling
 *   class used as a JavaScript selector is invisible to every check we have
 *   (docs-repo:nebula-admin/modernization/OPEN-WAVES.md D6).
 */
class NavTrigger extends Template
{
    public function __construct(
        Context $context,
        private readonly Theme $themeConfig,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getMode(): string
    {
        return $this->themeConfig->getConfigNavPosition();
    }

    public function isToolbarMode(): bool
    {
        return $this->getMode() === ConfigNavPosition::TOOLBAR;
    }

    protected function _prepareLayout()
    {
        $this->pageConfig->addBodyClass('nebula-config-nav-' . $this->getMode());

        return parent::_prepareLayout();
    }
}
