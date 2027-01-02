<?php

declare(strict_types=1);

namespace Nebula\Core\Block\Menu;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Nebula\Core\Api\V1\MenuPositionResolverInterface;
use Nebula\Core\Model\Config\Source\MenuPosition;
use Nebula\Core\Model\Menu\StoreViewLinks;

/**
 * The "Store Views" section of the admin menu, a child of the menu block. Each menu template prints
 * it as its last entry, so the template follows the menu position. Remove it by layout with its
 * name, `nebula.menu.store_views`.
 *
 * @phpstan-import-type StoreViewGroup from StoreViewLinks
 */
class StoreViews extends Template
{
    private const DEFAULT_TEMPLATE = 'Magento_Backend::menu/store_views.phtml';

    private const POSITION_TEMPLATES = [
        MenuPosition::TOP => 'Magento_Backend::menu/store_views_top.phtml',
        MenuPosition::MAGENTO => 'Magento_Backend::menu/store_views_magento.phtml',
    ];

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly StoreViewLinks $links,
        private readonly MenuPositionResolverInterface $positionResolver,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return list<StoreViewGroup>
     */
    public function getGroups(): array
    {
        return $this->links->getGroups();
    }

    /**
     * For the cache key of the menu block, which caches this section with its own HTML.
     */
    public function getStateKey(): string
    {
        return $this->links->getStateKey();
    }

    /**
     * A template set by layout wins over the one for the menu position.
     */
    public function getTemplate()
    {
        return parent::getTemplate()
            ?: self::POSITION_TEMPLATES[$this->positionResolver->getPosition()] ?? self::DEFAULT_TEMPLATE;
    }
}
