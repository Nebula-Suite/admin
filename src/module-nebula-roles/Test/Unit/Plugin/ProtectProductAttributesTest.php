<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Plugin;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper;
use Magento\Catalog\Model\Attribute\ScopeOverriddenValue;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\CatalogInventory\Model\Stock\Item;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\StockValues;
use Nebula\Roles\Plugin\ProtectProductAttributes;

/**
 * The save-side half of field-level product ACL.
 *
 * Two properties matter and both are easy to get wrong:
 *
 *  1. A denied admin cannot change a protected attribute. (The gate works.)
 *  2. A denied admin can still save everything else, and a payload that simply
 *     does not carry the attribute is not a change. (Diff, never strip — the
 *     destructive failure, because stripping wipes a price the caller never
 *     mentioned.)
 */
class ProtectProductAttributesTest extends TestCase
{
    private const MAP = [
        'Nebula_Roles::product_price' => ['price', 'cost'],
        'Nebula_Roles::product_inventory' => ['qty'],
    ];

    /**
     * @param array<string, mixed> $newData
     * @param array<string, mixed>|null $storedData null = product does not exist
     */
    private function plugin(bool $allowed, array $newData, ?array $storedData, ?int $userId = 1): array
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($allowed);

        $guard = new FieldAclGuard($authorization, self::MAP);

        $product = $this->createMock(Product::class);
        $product->method('getSku')->willReturn('SKU-1');
        $product->method('hasData')->willReturnCallback(
            static fn (string $k): bool => array_key_exists($k, $newData)
        );
        $product->method('getData')->willReturnCallback(
            static fn (string $k = ''): mixed => $newData[$k] ?? null
        );
        $product->method('getCustomAttribute')->willReturn(null);
        $product->method('getExtensionAttributes')->willReturn(null);

        $repository = $this->createMock(ProductRepositoryInterface::class);

        if ($storedData === null) {
            $repository->method('get')->willThrowException(new NoSuchEntityException(__('nope')));
        } else {
            $old = $this->createMock(Product::class);
            $old->method('getData')->willReturnCallback(
                static fn (string $k = ''): mixed => $k === '' ? $storedData : ($storedData[$k] ?? null)
            );
            $old->method('getExtensionAttributes')->willReturn(null);
            $repository->method('get')->willReturn($old);
        }

        $userContext = $this->createMock(UserContextInterface::class);
        $userContext->method('getUserId')->willReturn($userId);

        return [new ProtectProductAttributes(
            $guard,
            $repository,
            $userContext,
            $this->createMock(ScopeOverriddenValue::class),
            $this->createMock(EavConfig::class),
            $this->storeManager()
        ), $product];
    }

    public function testASaveWithoutAUserIsNotGated(): void
    {
        [$plugin, $product] = $this->plugin(false, ['price' => '5.00'], ['price' => '9.99'], null);

        $result = $plugin->beforeSave($this->createMock(ProductRepositoryInterface::class), $product);

        $this->assertSame($product, $result[0]);
    }

    public function testADeniedAdminCannotChangeAProtectedAttribute(): void
    {
        [$plugin, $product] = $this->plugin(false, ['price' => '5.00'], ['price' => '9.99']);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessageMatches('/price/');

        $plugin->beforeSave($this->createMock(ProductRepositoryInterface::class), $product);
    }

    public function testAnAllowedAdminCanChangeIt(): void
    {
        [$plugin, $product] = $this->plugin(true, ['price' => '5.00'], ['price' => '9.99']);

        $result = $plugin->beforeSave($this->createMock(ProductRepositoryInterface::class), $product);

        self::assertSame($product, $result[0]);
    }

    public function testAPayloadThatDoesNotCarryTheAttributeIsNotAChange(): void
    {
        // The destructive case. Stripping would wipe a price the caller never
        // mentioned; diffing lets a partial save through untouched.
        [$plugin, $product] = $this->plugin(false, ['name' => 'New name'], ['price' => '9.99']);

        $result = $plugin->beforeSave($this->createMock(ProductRepositoryInterface::class), $product);

        self::assertSame($product, $result[0]);
    }

    public function testResavingTheSameValueIsNotAChange(): void
    {
        // The admin form reloads the product and posts it back whole, so a
        // denied admin editing the name still sends the stored price.
        [$plugin, $product] = $this->plugin(false, ['price' => '9.99', 'name' => 'x'], ['price' => '9.99']);

        $result = $plugin->beforeSave($this->createMock(ProductRepositoryInterface::class), $product);

        self::assertSame($product, $result[0]);
    }

    public function testNumericallyEqualValuesAreNotAChange(): void
    {
        // A form posts 9.9900 where the database holds 9.99. Refusing that would
        // lock a permitted admin out of their own product.
        [$plugin, $product] = $this->plugin(false, ['price' => '9.9900'], ['price' => '9.99']);

        $result = $plugin->beforeSave($this->createMock(ProductRepositoryInterface::class), $product);

        self::assertSame($product, $result[0]);
    }

    public function testSettingAProtectedAttributeOnANewProductIsRefused(): void
    {
        [$plugin, $product] = $this->plugin(false, ['price' => '5.00'], null);

        $this->expectException(AuthorizationException::class);

        $plugin->beforeSave($this->createMock(ProductRepositoryInterface::class), $product);
    }

    public function testCreatingAProductWithoutTouchingProtectedAttributesIsAllowed(): void
    {
        [$plugin, $product] = $this->plugin(false, ['name' => 'New'], null);

        $result = $plugin->beforeSave($this->createMock(ProductRepositoryInterface::class), $product);

        self::assertSame($product, $result[0]);
    }

    public function testAnEmptyValueOnANewProductIsNotAnAttemptToSetOne(): void
    {
        [$plugin, $product] = $this->plugin(false, ['price' => ''], null);

        $result = $plugin->beforeSave($this->createMock(ProductRepositoryInterface::class), $product);

        self::assertSame($product, $result[0]);
    }

    public function testASecondProtectedGroupIsGuardedIndependently(): void
    {
        // Identity, not just payload: the exception must name the attribute that
        // was refused, or a caller cannot tell which permission they lack.
        [$plugin, $product] = $this->plugin(false, ['qty' => 42], ['qty' => 7]);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessageMatches('/qty/');

        $plugin->beforeSave($this->createMock(ProductRepositoryInterface::class), $product);
    }

    /**
     * Regression: qty set as plain product data must win over the stock item.
     *
     * A product loaded from the repository always carries a stock item holding
     * the STORED qty, while the admin form posts qty as ordinary data. Reading
     * the stock item first compared the stored value against itself, found no
     * difference, and let a qty change through — the gate reporting success
     * while enforcing nothing. The other tests here could not catch it because a
     * mocked product has no stock item; it took the real repository. So this one
     * gives the product a stock item that disagrees with the posted value.
     *
     * CI RUNS THIS TEST (#323). From 2026-09-18 it was grouped `needs-magento-image` and CI
     * excluded that group, because it mocked the GENERATED
     * `Magento\Catalog\Api\Data\ProductExtensionInterface` directly and the mock builder raised
     * `UnknownTypeException` on a checkout without a built Magento root — the one-test gap between
     * a local count and a CI count. The namespace-release merge dropped the exclusion and made the
     * test bare-platform-safe: the bootstrap registers Magento's unit-test autoloader, which emits
     * the empty extension interface, and the `ProductExtensionWithStockItem` fixture below declares
     * `getStockItem()` on top of it. Do not reintroduce an `--exclude-group` for this; a test
     * excluded by CI is invisible red, and this one guards the qty half of the field-ACL gate.
     */
    public function testQtyPostedAsProductDataBeatsTheStoredStockItem(): void
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(false);
        $guard = new FieldAclGuard($authorization, self::MAP);

        // The stock item must really be there, holding the STORED qty, or this
        // test passes under both orderings and proves nothing.
        $stockItem = $this->createMock(\Magento\CatalogInventory\Api\Data\StockItemInterface::class);
        $stockItem->method('getQty')->willReturn(7.0);

        // Magento's unit autoloader emits an empty extension interface before DI compilation.
        // Declare the stock-item contract explicitly so this test also runs on a bare CI platform.
        $extension = $this->createMock(ProductExtensionWithStockItem::class);
        $extension->method('getStockItem')->willReturn($stockItem);

        $product = $this->createMock(Product::class);
        $product->method('getSku')->willReturn('SKU-1');
        $product->method('hasData')->willReturnCallback(static fn (string $k): bool => $k === 'qty');
        $product->method('getData')->willReturnCallback(
            static fn (string $k = ''): mixed => $k === 'qty' ? 999 : null
        );
        $product->method('getCustomAttribute')->willReturn(null);
        $product->method('getExtensionAttributes')->willReturn($extension);

        $old = $this->createMock(Product::class);
        $old->method('getData')->willReturnCallback(
            static fn (string $k = ''): mixed => $k === '' ? ['qty' => 7] : ($k === 'qty' ? 7 : null)
        );
        $old->method('getExtensionAttributes')->willReturn(null);

        $repository = $this->createMock(ProductRepositoryInterface::class);
        $repository->method('get')->willReturn($old);

        $userContext = $this->createMock(UserContextInterface::class);
        $userContext->method('getUserId')->willReturn(1);

        $plugin = new ProtectProductAttributes(
            $guard,
            $repository,
            $userContext,
            $this->createMock(ScopeOverriddenValue::class),
            $this->createMock(EavConfig::class),
            $this->storeManager()
        );

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessageMatches('/qty/');

        $plugin->beforeSave($this->createMock(ProductRepositoryInterface::class), $product);
    }

    public function testSendingBackTheConfiguredValueOfAUseConfigFieldIsNotAChange(): void
    {
        $stored = ['max_sale_qty' => '0.0000', 'use_config_max_sale_qty' => '1'];
        [$plugin, $product] = $this->stockRoundTrip(
            ['max_sale_qty' => 10000, 'use_config_max_sale_qty' => true, 'notify_stock_qty' => 1,
                'use_config_notify_stock_qty' => true, 'enable_qty_increments' => false,
                'use_config_enable_qty_inc' => true],
            $stored + ['use_config_notify_stock_qty' => '1', 'enable_qty_increments' => '1',
                'use_config_enable_qty_inc' => '1']
        );

        $result = $plugin->beforeSave($this->createMock(ProductRepositoryInterface::class), $product);

        self::assertSame($product, $result[0]);
    }

    public function testSwitchingUseConfigOffIsAChange(): void
    {
        [$plugin, $product] = $this->stockRoundTrip(
            ['max_sale_qty' => 7, 'use_config_max_sale_qty' => false],
            ['max_sale_qty' => '0.0000', 'use_config_max_sale_qty' => '1']
        );

        $this->expectException(AuthorizationException::class);

        $plugin->beforeSave($this->createMock(ProductRepositoryInterface::class), $product);
    }

    /**
     * A REST save by a role without the inventory permission.
     *
     * @param array<string, mixed> $sent
     * @param array<string, mixed> $stored
     */
    private function stockRoundTrip(array $sent, array $stored): array
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(false);
        $guard = new FieldAclGuard(
            $authorization,
            ['Nebula_Roles::product_inventory' => StockValues::CODES]
        );

        $withStock = function (array $values): Product {
            $item = $this->createMock(Item::class);
            $item->method('getData')->willReturnCallback(static fn (string $k = ''): mixed => $values[$k] ?? null);
            $extension = $this->createMock(ProductExtensionWithStockItem::class);
            $extension->method('getStockItem')->willReturn($item);
            $product = $this->createMock(Product::class);
            $product->method('getSku')->willReturn('SKU-1');
            $product->method('getData')->willReturnCallback(static fn (string $k = ''): mixed => $k === '' ? [] : null);
            $product->method('getExtensionAttributes')->willReturn($extension);

            return $product;
        };

        $repository = $this->createMock(ProductRepositoryInterface::class);
        $repository->method('get')->willReturn($withStock($stored));
        $userContext = $this->createMock(UserContextInterface::class);
        $userContext->method('getUserId')->willReturn(1);

        return [new ProtectProductAttributes(
            $guard,
            $repository,
            $userContext,
            $this->createMock(ScopeOverriddenValue::class),
            $this->createMock(EavConfig::class),
            $this->storeManager()
        ), $withStock($sent)];
    }

    /**
     * "Use Default Value" reaches the check as null for a price and as false for a date.
     */
    #[DataProvider('useDefaultProvider')]
    public function testUseDefaultPassesOnlyWhereNothingIsLost(
        mixed $sent,
        int $storeId,
        string $attributeScope,
        ?int $overriddenAt,
        bool $refused,
        string $overridden = 'special_price',
        bool $fromForm = true,
        bool $singleStore = false
    ): void {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(false);

        $product = $this->createMock(Product::class);
        $product->method('getSku')->willReturn('SKU-1');
        $product->method('getStoreId')->willReturn('posted-store');
        $product->method('hasData')->willReturnCallback(static fn (string $k): bool => $k === 'special_price');
        $product->method('getData')->willReturn($sent);

        $old = $this->createMock(Product::class);
        $old->method('getData')->willReturn(['special_price' => '8.0000']);
        $repository = $this->createMock(ProductRepositoryInterface::class);
        $readFor = null;
        $repository->method('get')->willReturnCallback(
            static function (string $sku, bool $edit, ?int $id, bool $reload) use ($old, &$readFor): Product {
                $readFor = $reload ? $id : null;

                return $old;
            }
        );

        $userContext = $this->createMock(UserContextInterface::class);
        $userContext->method('getUserId')->willReturn(1);

        $scope = $this->createMock(ScopeOverriddenValue::class);
        $scope->method('containsValue')
            ->willReturnCallback(static fn (string $type, Product $entity, string $code, int $id): bool
                => $entity === $old && $code === $overridden && $id === $overriddenAt);

        $attribute = $this->createMock(Attribute::class);
        $attribute->method('isScopeGlobal')->willReturn($attributeScope === 'global');
        $attribute->method('isScopeWebsite')->willReturn($attributeScope === 'website');
        $eavConfig = $this->createMock(EavConfig::class);
        $eavConfig->method('getAttribute')->willReturn($attribute);

        $plugin = new ProtectProductAttributes(
            new FieldAclGuard($authorization, ['Nebula_Roles::product_price' => ['special_price', 'price']]),
            $repository,
            $userContext,
            $scope,
            $eavConfig,
            $this->storeManager($storeId, 'posted-store', $singleStore)
        );

        if ($refused) {
            $this->expectException(AuthorizationException::class);
            $this->expectExceptionMessageMatches('/special_price/');
        }

        if ($fromForm) {
            $plugin->afterInitialize($this->createMock(Helper::class), $product);
        } else {
            $plugin->beforeSave($this->createMock(ProductRepositoryInterface::class), $product);
        }
        self::assertSame($storeId, $readFor);
    }

    /**
     * Store views 1 and 2 are on one website, 3 on another.
     *
     * @return array<string, array{0: mixed, 1: int, 2: string, 3: ?int, 4: bool, 5?: string, 6?: bool, 7?: bool}>
     */
    public static function useDefaultProvider(): array
    {
        return [
            'inherited price' => [null, 2, 'website', null, false],
            'inherited date' => [false, 2, 'website', null, false],
            'inherited, another website has its own' => [null, 2, 'website', 3, false],
            'inherited per store view, a sibling has its own' => [null, 2, 'store', 1, false],
            'drops the website\'s own price' => [null, 2, 'website', 2, true],
            'drops the website\'s own date' => [false, 2, 'website', 2, true],
            'drops the price a sibling store view holds' => [null, 2, 'website', 1, true],
            'drops the store view\'s own price' => [null, 2, 'store', 2, true],
            'deletes a global price' => [null, 2, 'global', null, true],
            'deletes the default value itself' => [null, 0, 'website', null, true],
            'an emptied field is stored as empty' => ['', 2, 'website', null, true],
            'another price' => ['3', 2, 'website', null, true],
            'a sibling store view holds another protected value' => [null, 2, 'website', 1, true, 'price'],
            'this store view holds another protected value' => [null, 2, 'website', 2, false, 'price'],
            'the only store view, inherited' => [null, 1, 'website', null, false, 'price', true, true],
            'the only store view holds another protected value' => [null, 1, 'website', 1, true, 'price', true, true],
            'REST has no use default' => [null, 2, 'website', null, true, 'special_price', false],
        ];
    }

    private function storeManager(int $id = 0, ?string $posted = null, bool $single = false): StoreManagerInterface
    {
        $stores = [];
        foreach ([0 => 0, 1 => 1, 2 => 1, 3 => 2] as $storeId => $websiteId) {
            $stores[$storeId] = $this->createMock(StoreInterface::class);
            $stores[$storeId]->method('getId')->willReturn($storeId);
            $stores[$storeId]->method('getWebsiteId')->willReturn($websiteId);
        }
        $manager = $this->createMock(StoreManagerInterface::class);
        $manager->method('hasSingleStore')->willReturn($single);
        $manager->method('getStore')->willReturnCallback(
            static fn (mixed $asked = null): StoreInterface => $stores[$asked === $posted ? $id : $asked]
        );
        unset($stores[0]);
        $manager->method('getStores')->willReturn($stores);

        return $manager;
    }

    /**
     * Product 7 is stored as SKU-1 at 9.99, product 8 as SKU-2 at 5.00.
     */
    #[DataProvider('renameProvider')]
    public function testTheProductWithTheIdIsComparedWhateverSkuIsSent(
        mixed $id,
        string $sku,
        ?string $price,
        bool $refused
    ): void {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(false);
        $userContext = $this->createMock(UserContextInterface::class);
        $userContext->method('getUserId')->willReturn(1);

        $stored = [];
        foreach (['7' => ['SKU-1', '9.99'], '8' => ['SKU-2', '5.00']] as $storedId => [$storedSku, $storedPrice]) {
            $old = $this->createMock(Product::class);
            $old->method('getData')->willReturn(['price' => $storedPrice]);
            $stored[$storedId] = $stored[$storedSku] = $old;
        }
        $find = static fn (mixed $key): Product
            => $stored[$key] ?? throw new NoSuchEntityException(__('nope'));
        $repository = $this->createMock(ProductRepositoryInterface::class);
        $repository->method('get')->willReturnCallback($find);
        $repository->method('getById')->willReturnCallback($find);

        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn($id);
        $product->method('getSku')->willReturn($sku);
        $product->method('hasData')->willReturnCallback(
            static fn (string $k): bool => $k === 'price' && $price !== null
        );
        $product->method('getData')->willReturn($price);

        $plugin = new ProtectProductAttributes(
            new FieldAclGuard($authorization, self::MAP),
            $repository,
            $userContext,
            $this->createMock(ScopeOverriddenValue::class),
            $this->createMock(EavConfig::class),
            $this->storeManager()
        );

        if ($refused) {
            $this->expectException(AuthorizationException::class);
            $this->expectExceptionMessageMatches('/price/');
        }

        self::assertSame($product, $plugin->beforeSave($repository, $product)[0]);
    }

    /**
     * @return array<string, array{mixed, string, ?string, bool}>
     */
    public static function renameProvider(): array
    {
        return [
            'new SKU, same price' => ['7', 'SKU-NEW', '9.9900', false],
            'new SKU, no price sent' => ['7', 'SKU-NEW', null, false],
            'new SKU and another price' => ['7', 'SKU-NEW', '5.00', true],
            'new SKU and an emptied price' => ['7', 'SKU-NEW', '', true],
            'another product\'s SKU with that product\'s price' => ['7', 'SKU-2', '5.00', true],
            'no SKU, another price' => ['7', '', '5.00', true],
            'new product with a price' => [null, 'SKU-NEW', '9.99', true],
            'new product without a price' => [null, 'SKU-NEW', null, false],
            'an id that does not exist, with the SKU and price of one that does' => ['99', 'SKU-1', '9.99', true],
            'no id, found by SKU, same price' => [null, 'SKU-1', '9.99', false],
            'no id, found by SKU, another price' => [null, 'SKU-1', '5.00', true],
        ];
    }

    public function testUnprotectedAttributesAreNeverConsidered(): void
    {
        [$plugin, $product] = $this->plugin(false, ['name' => 'A', 'description' => 'B'], ['name' => 'Z']);

        $result = $plugin->beforeSave($this->createMock(ProductRepositoryInterface::class), $product);

        self::assertSame($product, $result[0]);
    }
}

/** Unit fixture for the CatalogInventory extension attribute, with or without generated DI. */
interface ProductExtensionWithStockItem extends \Magento\Catalog\Api\Data\ProductExtensionInterface
{
    public function getStockItem();
}
