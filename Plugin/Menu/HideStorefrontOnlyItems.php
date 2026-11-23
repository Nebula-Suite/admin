<?php

declare(strict_types=1);

namespace Nebula\Core\Plugin\Menu;

use Magento\Backend\Block\Menu as MenuBlock;
use Magento\Backend\Model\Menu\Item;
use Nebula\Core\Model\Storefront\StorefrontOnlyFeatures;

/**
 * Hides storefront-only features from the admin menu when no store view runs a Nebula theme.
 *
 * Decided at render time through `isDisabled()` rather than in the menu converter: the converted
 * menu is cached, and a theme change on a store view would otherwise wait for a menu cache flush.
 * The menu iterator drops disabled items, so the entry and its route both leave the menu.
 */
class HideStorefrontOnlyItems
{
    /**
     * @param StorefrontOnlyFeatures $features
     */
    public function __construct(private readonly StorefrontOnlyFeatures $features)
    {
    }

    /**
     * @param Item $subject
     * @param bool $result
     * @return bool
     */
    public function afterIsDisabled(Item $subject, $result)
    {
        return $result || $this->features->isMenuHidden((string) $subject->getId());
    }

    /**
     * @param MenuBlock $subject
     * @param array<int|string, mixed> $result
     * @return array<int|string, mixed>
     */
    public function afterGetCacheKeyInfo(MenuBlock $subject, $result)
    {
        if (is_array($result)) {
            $result[] = $this->features->menuCacheKey();
        }

        return $result;
    }
}
