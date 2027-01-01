<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Plugin;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Bundle\Model\Link;
use Magento\Bundle\Model\Option;
use Magento\Catalog\Api\Data\ProductExtension;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\CustomOptionPriceCheck;
use Nebula\Roles\Model\PricedBundleItems;
use Nebula\Roles\Model\PriceRows;
use Nebula\Roles\Plugin\ProtectProductPriceRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProtectProductPriceRowsTest extends TestCase
{
    /**
     * @return array<string, array{0: mixed, 1: int, 2: bool}>
     */
    public static function postedStores(): array
    {
        return [
            'none posted' => [null, 0, true],
            'the opened one' => ['2', 2, true],
            'another one' => ['2', 0, false],
        ];
    }

    #[DataProvider('postedStores')]
    public function testAFormSaveStaysOnTheOpenedStoreView(mixed $posted, int $opened, bool $allowed): void
    {
        $request = $this->createStub(Http::class);
        $request->method('getPost')->willReturn($posted === null ? [] : ['store_id' => $posted]);
        $request->method('getParam')->willReturn($opened);

        if (!$allowed) {
            $this->expectException(AuthorizationException::class);
        }

        $this->assertNull($this->plugin($request, false)->beforeInitialize(
            $this->createStub(Helper::class),
            $this->createStub(Product::class)
        ));
    }

    public function testANewProductMayNotBringTierPrices(): void
    {
        $product = $this->createStub(Product::class);
        $product->method('getData')->willReturnMap([
            ['tier_price', null, [['website_id' => 0, 'cust_group' => 32000, 'price_qty' => 2, 'price' => 1]]],
        ]);

        $this->expectException(AuthorizationException::class);

        $this->plugin($this->createStub(Http::class), false)
            ->beforeSave($this->createStub(ProductRepositoryInterface::class), $product);
    }

    public function testAFormSaveChecksOptionsWithoutTheSaveOptionsFlag(): void
    {
        $option = new class {
            public function getType(): string
            {
                return 'field';
            }

            public function getOptionId(): int
            {
                return 1;
            }

            public function getPrice(): string
            {
                return '2';
            }

            public function getPriceType(): string
            {
                return 'fixed';
            }

            public function getValues(): ?array
            {
                return null;
            }
        };
        $product = $this->createStub(Product::class);
        $product->method('hasData')->willReturn(true);
        $product->method('getOptions')->willReturn([$option]);

        $this->expectException(AuthorizationException::class);

        $request = $this->createStub(Http::class);
        $request->method('getPost')->willReturnMap([['affect_product_custom_options', null, '1']]);

        $this->plugin($request, false)->afterInitialize($this->createStub(Helper::class), $product);
    }

    public function testAFormWithoutTheOptionsSectionKeepsTheStoredOptions(): void
    {
        $product = $this->formProduct(['options' => []]);

        $this->plugin($this->createStub(Http::class), false)
            ->afterInitialize($this->createStub(Helper::class), $product);

        $this->assertFalse($product->hasData('options'));
        $this->assertTrue($product->getData('options_saved'));
    }

    public function testAFormSaveLeavesTheStoredTierPricesAlone(): void
    {
        $product = $this->formProduct(['tier_price' => []]);

        $this->plugin($this->createStub(Http::class), false)
            ->afterInitialize($this->createStub(Helper::class), $product);

        $this->assertNull($product->getData('tier_price'));
    }

    /**
     * @return array<string, array{0: array<int, array{0: int, 1: int[]|null}>, 1: array<int, int>, 2: bool}>
     */
    public static function savedBundles(): array
    {
        return [
            'unchanged, with a priced item that is not listed' => [[[1, [4, 5]], [2, [6]]], [4 => 1, 9 => 1], true],
            'an item gone, nothing else priced' => [[[1, [4]], [2, [6]]], [4 => 1], true],
            'an item gone, with a priced one not listed in another option' => [[[1, [4]], [2, [6]]], [9 => 2], false],
            'an option gone, with a priced item not listed in it' => [[[2, [6]]], [9 => 1], false],
            'an item moved to another option' => [[[1, [4]], [2, [5, 6]]], [5 => 1], false],
            'an option without listed items gone' => [[[1, [4, 5]], [2, [6]]], [9 => 3], false],
            'an option sent twice' => [[[1, [4, 5]], [1, [5]], [2, [6]]], [4 => 1], false],
            'an item sent twice' => [[[1, [4, 5, 5]], [2, [6]]], [4 => 1], false],
            'an item sent in two options' => [[[1, [4, 5]], [2, [5, 6]]], [4 => 1], false],
            'two new options with new items' => [[[1, [4, 5]], [2, [6]], [0, [0, 0]], [0, [0]]], [4 => 1], true],
            'items left out, which keeps them' => [[[1, null], [2, null]], [4 => 1, 9 => 2], true],
            'an option gone, items of the other left out' => [[[2, null]], [4 => 1], false],
            'no items' => [[[1, []], [2, [6]]], [4 => 1], false],
        ];
    }

    /**
     * @param array<int, array{0: int, 1: int[]|null}> $options option and item ids
     * @param array<int, int> $priced option id by item id, as stored
     */
    #[DataProvider('savedBundles')]
    public function testABundleSaveRemovesNoPricedItem(array $options, array $priced, bool $allowed): void
    {
        if ($allowed) {
            $this->expectNotToPerformAssertions();
        } else {
            $this->expectException(AuthorizationException::class);
        }

        $products = $this->createStub(ProductRepositoryInterface::class);
        $products->method('getById')->willReturn($this->bundle([[1, [4, 5]], [2, [6]]]));
        $pricedItems = $this->createStub(PricedBundleItems::class);
        $pricedItems->method('get')->willReturn($priced);

        $this->plugin($this->createStub(Http::class), false, $products, $pricedItems)
            ->beforeSave($products, $this->bundle($options));
    }

    public function testThePriceRightAllowsAnyRows(): void
    {
        $product = $this->createMock(Product::class);
        $product->expects($this->never())->method('getData');

        $this->plugin($this->createStub(Http::class), true)
            ->beforeSave($this->createStub(ProductRepositoryInterface::class), $product);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function formProduct(array $data): Product
    {
        $product = $this->getStubBuilder(Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getSku', 'getStoreId', 'getExtensionAttributes'])
            ->getStub();

        return $product->setData($data);
    }

    /**
     * @param array<int, array{0: int, 1: int[]|null}> $options option and item ids; item 4 has a price
     */
    private function bundle(array $options): Product
    {
        $bundleOptions = [];
        foreach ($options as [$optionId, $itemIds]) {
            $links = $itemIds === null ? null : array_map(
                fn (int $id): Link => $this->bare(Link::class)->setData(['id' => $id, 'price' => $id === 4 ? 2 : 0]),
                $itemIds
            );
            $bundleOptions[] = $this->bare(Option::class)->setData(['option_id' => $optionId, 'product_links' => $links]);
        }

        $extension = new class ($bundleOptions) extends ProductExtension {
            /** @param Option[] $options */
            public function __construct(private readonly array $options)
            {
            }

            public function getBundleProductOptions(): array
            {
                return $this->options;
            }
        };
        $product = $this->getStubBuilder(Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getSku', 'getStoreId', 'getTypeId', 'getExtensionAttributes'])
            ->getStub();
        $product->method('getId')->willReturn(1);
        $product->method('getExtensionAttributes')->willReturn($extension);

        return $product->setData(['type_id' => 'bundle', 'price_type' => 1]);
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private function bare(string $class): object
    {
        return (new \ReflectionClass($class))->newInstanceWithoutConstructor();
    }

    private function plugin(
        Http $request,
        bool $editable,
        ?ProductRepositoryInterface $products = null,
        ?PricedBundleItems $pricedItems = null
    ): ProtectProductPriceRows {
        $guard = $this->createStub(FieldAclGuard::class);
        $guard->method('isEditable')->willReturn($editable);
        $user = $this->createStub(UserContextInterface::class);
        $user->method('getUserId')->willReturn(5);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturnCallback(function (mixed $id): StoreInterface {
            $store = $this->createStub(StoreInterface::class);
            $store->method('getId')->willReturn((int) $id);

            return $store;
        });

        return new ProtectProductPriceRows(
            $guard,
            $products ?? $this->createStub(ProductRepositoryInterface::class),
            $user,
            $stores,
            $request,
            new PriceRows(),
            $pricedItems ?? $this->createStub(PricedBundleItems::class),
            new CustomOptionPriceCheck(new PriceRows(), $this->createStub(ResourceConnection::class))
        );
    }
}
