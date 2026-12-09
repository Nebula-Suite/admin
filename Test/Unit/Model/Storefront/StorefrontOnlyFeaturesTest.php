<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Model\Storefront;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Core\Model\Storefront\NebulaStorefrontStores;
use Nebula\Core\Model\Storefront\StorefrontOnlyFeatures;
use PHPUnit\Framework\TestCase;

/**
 * The three states issue #135 asks for: mixed store views show the notice, no Nebula store view
 * hides the menu, and the override shows it again.
 */
class StorefrontOnlyFeaturesTest extends TestCase
{
    private const THEMES = [
        ['theme_id' => '1', 'parent_id' => null, 'theme_path' => 'Magento/blank'],
        ['theme_id' => '2', 'parent_id' => '1', 'theme_path' => 'Magento/luma'],
        ['theme_id' => '3', 'parent_id' => null, 'theme_path' => 'Nebula/Storefront'],
        ['theme_id' => '4', 'parent_id' => '3', 'theme_path' => 'Acme/shop'],
        ['theme_id' => '5', 'parent_id' => '6', 'theme_path' => 'Loop/a'],
        ['theme_id' => '6', 'parent_id' => '5', 'theme_path' => 'Loop/b'],
    ];

    private const FEATURES = [
        'Nebula_ProductLabel::manage' => ['label' => 'Product labels', 'action_prefix' => 'nebula_product_label_'],
    ];

    /**
     * @return void
     */
    public function testThemeChainDecidesNebula(): void
    {
        $stores = $this->stores([]);

        $this->assertTrue($stores->isNebulaTheme('3'));
        $this->assertTrue($stores->isNebulaTheme('4'), 'a child of a Nebula theme counts');
        $this->assertFalse($stores->isNebulaTheme('2'));
        $this->assertFalse($stores->isNebulaTheme(''));
        $this->assertFalse($stores->isNebulaTheme('5'), 'a parent loop ends instead of spinning');
    }

    /**
     * @return void
     */
    public function testMixedStoreViewsKeepMenuAndNameTheOthers(): void
    {
        $stores = $this->stores(['nebula' => '4', 'luma' => '2', 'off' => ['2', false]]);
        $features = $this->features($stores, false);

        $this->assertFalse($features->isMenuHidden('Nebula_ProductLabel::manage'));
        $this->assertSame(
            ['luma'],
            array_map(static fn ($store) => $store->getCode(), $stores->nonNebulaStores()),
            'inactive store views are not named'
        );
        $this->assertSame('storefront-only:shown', $features->menuCacheKey());
    }

    /**
     * @return void
     */
    public function testNoNebulaStoreViewHidesListedItemsOnly(): void
    {
        $features = $this->features($this->stores(['luma' => '2', 'other' => '1']), false);

        $this->assertTrue($features->isMenuHidden('Nebula_ProductLabel::manage'));
        $this->assertFalse($features->isMenuHidden('Magento_Catalog::catalog_products'));
        $this->assertSame('storefront-only:hidden', $features->menuCacheKey());
    }

    /**
     * @return void
     */
    public function testOverrideShowsMenu(): void
    {
        $features = $this->features($this->stores(['luma' => '2']), true);

        $this->assertFalse($features->isMenuHidden('Nebula_ProductLabel::manage'));
        $this->assertSame('storefront-only:shown', $features->menuCacheKey());
    }

    /**
     * @return void
     */
    public function testActionPrefixFindsFeaturePages(): void
    {
        $features = $this->features($this->stores([]), false);

        $this->assertSame('Product labels', $features->labelForAction('nebula_product_label_edit'));
        $this->assertNull($features->labelForAction('catalog_product_edit'));
    }

    /**
     * @param array<string, string|array{0: string, 1: bool}> $storeThemes store code => theme id, or [theme id, active]
     * @return NebulaStorefrontStores
     */
    private function stores(array $storeThemes): NebulaStorefrontStores
    {
        $storeModels = [];
        $config = [];

        foreach ($storeThemes as $code => $theme) {
            [$themeId, $active] = is_array($theme) ? $theme : [$theme, true];
            $store = $this->createStub(StoreInterface::class);
            $store->method('getCode')->willReturn($code);
            $store->method('getIsActive')->willReturn($active ? '1' : '0');
            $storeModels[] = $store;
            $config[$code] = $themeId;
        }

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($storeModels);

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path, string $scope, ?string $code = null) => $config[$code] ?? null
        );

        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturn(self::THEMES);
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return new NebulaStorefrontStores($storeManager, $scopeConfig, $resource);
    }

    /**
     * @param NebulaStorefrontStores $stores
     * @param bool $override
     * @return StorefrontOnlyFeatures
     */
    private function features(NebulaStorefrontStores $stores, bool $override): StorefrontOnlyFeatures
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn($override);

        return new StorefrontOnlyFeatures($stores, $scopeConfig, self::FEATURES);
    }
}
