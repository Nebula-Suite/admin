<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Storefront;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Splits the active store views into those whose storefront theme is a Nebula theme and those whose
 * theme is not.
 *
 * A store view counts as Nebula when its `design/theme/theme_id` theme, or any parent up the theme
 * chain, has a theme path starting `Nebula/` (Nebula/Storefront, Nebula/StorefrontChild, a merchant child of
 * either). Inactive store views render nothing, so they are left out of both lists.
 *
 * The theme table is read directly, not through the theme provider or collection: both need an area
 * code, which a CLI run or an early admin plugin may not have (see StorefrontPairingCheck).
 */
class NebulaStorefrontStores
{
    public const THEME_PREFIX = 'Nebula/';

    /** Cycle guard for a corrupt parent chain, not a limit on real nesting. */
    private const MAX_DEPTH = 10;

    /** @var array<string, array{path: string, parent: string}>|null */
    private ?array $themes = null;

    /** @var array{nebula: StoreInterface[], other: StoreInterface[]}|null */
    private ?array $split = null;

    /**
     * @param StoreManagerInterface $storeManager
     * @param ScopeConfigInterface $scopeConfig
     * @param ResourceConnection $resource
     */
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * Whether at least one active store view renders a Nebula theme.
     *
     * @return bool
     */
    public function hasNebulaStore(): bool
    {
        return $this->split()['nebula'] !== [];
    }

    /**
     * Active store views whose theme is not a Nebula theme.
     *
     * @return StoreInterface[]
     */
    public function nonNebulaStores(): array
    {
        return $this->split()['other'];
    }

    /**
     * Whether a theme id is a Nebula theme or descends from one.
     *
     * @param string $themeId
     * @return bool
     */
    public function isNebulaTheme(string $themeId): bool
    {
        $themes = $this->themes();

        for ($depth = 0; $depth < self::MAX_DEPTH && isset($themes[$themeId]); $depth++) {
            if (str_starts_with($themes[$themeId]['path'], self::THEME_PREFIX)) {
                return true;
            }

            $themeId = $themes[$themeId]['parent'];
        }

        return false;
    }

    /**
     * @return array{nebula: StoreInterface[], other: StoreInterface[]}
     */
    private function split(): array
    {
        if ($this->split !== null) {
            return $this->split;
        }

        $split = ['nebula' => [], 'other' => []];

        foreach ($this->storeManager->getStores(false) as $store) {
            if (!$store->getIsActive()) {
                continue;
            }

            $themeId = (string) $this->scopeConfig->getValue(
                'design/theme/theme_id',
                ScopeInterface::SCOPE_STORE,
                $store->getCode()
            );

            $split[$this->isNebulaTheme($themeId) ? 'nebula' : 'other'][] = $store;
        }

        return $this->split = $split;
    }

    /**
     * Theme id to path and parent id, read once.
     *
     * @return array<string, array{path: string, parent: string}>
     */
    private function themes(): array
    {
        if ($this->themes !== null) {
            return $this->themes;
        }

        $this->themes = [];

        try {
            $connection = $this->resource->getConnection();
            $rows = $connection->fetchAll(
                $connection->select()->from(
                    $this->resource->getTableName('theme'),
                    ['theme_id', 'parent_id', 'theme_path']
                )
            );

            foreach ($rows as $row) {
                $this->themes[(string) $row['theme_id']] = [
                    'path' => (string) $row['theme_path'],
                    'parent' => (string) $row['parent_id'],
                ];
            }
        } catch (\Throwable) {
            $this->themes = [];
        }

        return $this->themes;
    }
}
