<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Plugin;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Model\Stock\Item;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\NoSuchEntityException;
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

        return [new ProtectProductAttributes($guard, $repository, $userContext), $product];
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

        $plugin = new ProtectProductAttributes($guard, $repository, $userContext);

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

        return [new ProtectProductAttributes($guard, $repository, $userContext), $withStock($sent)];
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
