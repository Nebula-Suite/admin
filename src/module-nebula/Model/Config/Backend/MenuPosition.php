<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Config\Backend;

use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\Cache\Type\Layout as LayoutCache;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\Value;

/**
 * Refreshes what the menu position changes, and nothing else.
 *
 * This used to clean `block_html` as well, which empties EVERY block cache entry on the install —
 * every admin screen, for every user — to refresh one sidebar.
 *
 * Nothing is needed here for the sidebar at all. Two separate mechanisms already cover it:
 *
 *   * `Block\Menu::getCacheKeyInfo()` folds `menupos:` into the key, so a changed position produces
 *     a DIFFERENT entry and the previously rendered menu can no longer be served whatever this
 *     method does. A correct key is not invalidation, though, which is what the second one is for.
 *   * `Observer\CleanSidebarCacheOnConfigChange` runs on `config_data_save_after` for ANY changed
 *     config value and drops the `BACKEND_MAINMENU` tag through `Model\Menu\SidebarCache`. This
 *     class extends `Value`, so that observer already fires on this very save. Calling
 *     `SidebarCache` from here as well would be a second caller doing the same clean on the same
 *     save.
 *
 * WHY THE OTHER TWO ARMS STAY. Both look redundant on a reading of the framework, neither has been
 * measured, and they are cheap where the block sweep was not.
 *
 *   * `layout` — `Merge::getCacheId()` is an md5 over the handle list and `AddMenuLayoutHandle` puts
 *     `nebula_menu_<position>` in it, so the key already differs per position. Dropping it on that
 *     reading alone trades a per-page rebuild against a stale page structure.
 *   * `config` — the parent `Value::afterSave()` invalidates this type, and
 *     `Magento\Config\Model\Config::save()` calls `reinit()`, which cleans and re-warms it. So the
 *     clean is very likely repeating the save path. It re-reads one config tree; the block sweep
 *     cost every other screen on the install.
 *
 * `Test\Unit\Model\Config\Backend\MenuPositionTest` is what keeps `block_html` from coming back.
 */
class MenuPosition extends Value
{
    private TypeListInterface $localCacheTypeList;

    public function __construct(
        \Magento\Framework\Model\Context $context,
        \Magento\Framework\Registry $registry,
        \Magento\Framework\App\Config\ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        ?\Magento\Framework\Model\ResourceModel\AbstractResource $resource = null,
        ?\Magento\Framework\Data\Collection\AbstractDb $resourceCollection = null,
        array $data = [],
    ) {
        $this->localCacheTypeList = $cacheTypeList;

        parent::__construct(
            $context,
            $registry,
            $config,
            $cacheTypeList,
            $resource,
            $resourceCollection,
            $data
        );
    }

    public function afterSave(): self
    {
        parent::afterSave();

        if (!$this->isValueChanged()) {
            return $this;
        }

        foreach ([ConfigCache::TYPE_IDENTIFIER, LayoutCache::TYPE_IDENTIFIER] as $type) {
            $this->localCacheTypeList->cleanType($type);
        }

        return $this;
    }
}
