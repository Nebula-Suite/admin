<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Plugin;

use Magento\Bundle\Model\Link;
use Magento\Bundle\Model\Option;
use Magento\Catalog\Api\Data\ProductExtension;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\TypeTransitionManager;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Api\AttributeInterface;
use Magento\Framework\DataObject;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\ActingUser;
use Nebula\Roles\Model\CustomOptionPriceCheck;
use Nebula\Roles\Model\DownloadableLinkPriceCheck;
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

    /**
     * @return array<string, array{0: array<string, mixed>, 1: array<int, int>, 2: bool, 3?: string, 4?: bool}>
     */
    public static function bundleTypes(): array
    {
        return [
            'no type sent' => [[], [4 => 1], true],
            'the same type' => [['type_id' => 'bundle'], [4 => 1], true],
            'no value as the type' => [['type_id' => null], [4 => 1], true],
            'an empty type' => [['type_id' => ''], [4 => 1], true],
            'made virtual' => [['type_id' => 'virtual'], [4 => 1], false],
            'made simple' => [['type_id' => 'simple'], [4 => 1], false],
            'made configurable' => [['type_id' => 'configurable'], [4 => 1], false],
            'made virtual, a priced item that is not listed' => [['type_id' => 'virtual'], [9 => 1], false],
            'made virtual, no item with a price' => [['type_id' => 'virtual'], [], true],
            'was not a bundle' => [['type_id' => 'simple'], [4 => 1], true, 'virtual'],
            'with the price right' => [['type_id' => 'virtual'], [4 => 1], true, 'bundle', true],
        ];
    }

    /**
     * @param array<string, mixed> $sent
     * @param array<int, int> $priced option id by item id, as stored
     */
    #[DataProvider('bundleTypes')]
    public function testARepositorySaveKeepsTheTypeThatSellsPricedItems(
        array $sent,
        array $priced,
        bool $allowed,
        string $storedType = 'bundle',
        bool $editable = false
    ): void {
        [$plugin, $products] = $this->bundleTypeCheck($priced, $allowed, $storedType, $editable);

        $plugin->beforeSave($products, $this->bundle([])->setData($sent));
    }

    /**
     * @param array<string, mixed> $sent
     * @param array<int, int> $priced option id by item id, as stored
     */
    #[DataProvider('bundleTypes')]
    public function testAFormSaveKeepsTheTypeThatSellsPricedItems(
        array $sent,
        array $priced,
        bool $allowed,
        string $storedType = 'bundle',
        bool $editable = false
    ): void {
        [$plugin] = $this->bundleTypeCheck($priced, $allowed, $storedType, $editable);
        $product = $this->bundle([])->setData($sent);
        $product->setOrigData('type_id', $storedType);

        $plugin->afterProcessProduct($this->createStub(TypeTransitionManager::class), null, $product);
    }

    /**
     * @param array<int, int> $priced option id by item id, as stored
     * @return array{0: ProtectProductPriceRows, 1: ProductRepositoryInterface}
     */
    private function bundleTypeCheck(array $priced, bool $allowed, string $storedType, bool $editable): array
    {
        if ($allowed) {
            $this->expectNotToPerformAssertions();
        } else {
            $this->expectExceptionObject(new AuthorizationException(
                __('Not enough permissions to edit the product field "%1".', 'bundle_selections')
            ));
        }

        $products = $this->createStub(ProductRepositoryInterface::class);
        $products->method('getById')->willReturn($this->bundle([[1, [4, 5]]])->setData('type_id', $storedType));
        $pricedItems = $this->createStub(PricedBundleItems::class);
        $pricedItems->method('get')->willReturn($priced);

        return [$this->plugin($this->createStub(Http::class), $editable, $products, $pricedItems), $products];
    }

    /**
     * @return array<string, array{0: array<int, int>, 1: bool}>
     */
    public static function swappedItems(): array
    {
        return [
            'no price anywhere' => [[], true],
            'another item priced' => [[9 => 1], true],
            'priced at another website' => [[5 => 1], false],
        ];
    }

    /**
     * @param array<int, int> $priced option id by item id, as stored
     */
    #[DataProvider('swappedItems')]
    public function testAPricedItemKeepsItsProduct(array $priced, bool $allowed): void
    {
        if ($allowed) {
            $this->expectNotToPerformAssertions();
        } else {
            $this->expectException(AuthorizationException::class);
        }

        $products = $this->createStub(ProductRepositoryInterface::class);
        $products->method('getById')->willReturn($this->bundle([[1, [4, 5]]]));
        $pricedItems = $this->createStub(PricedBundleItems::class);
        $pricedItems->method('get')->willReturn($priced);

        $this->plugin($this->createStub(Http::class), false, $products, $pricedItems)
            ->beforeSave($products, $this->bundle([[1, [4, 5]]], [5 => 'other']));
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
     * @param array<int, string> $skus by item id, where they are not the default
     */
    private function bundle(array $options, array $skus = []): Product
    {
        $bundleOptions = [];
        foreach ($options as [$optionId, $itemIds]) {
            $links = $itemIds === null ? null : array_map(
                fn (int $id): Link => $this->bare(Link::class)->setData([
                    'id' => $id,
                    'sku' => $skus[$id] ?? 'item-' . $id,
                    'price' => $id === 4 ? 2 : 0,
                ]),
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

            public function getDownloadableProductLinks(): ?array
            {
                return null;
            }
        };
        $product = $this->getStubBuilder(Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods([
                'getId',
                'getSku',
                'getStoreId',
                'getTypeId',
                'getExtensionAttributes',
                'getCustomAttribute',
            ])
            ->getStub();
        $product->method('getId')->willReturn(1);
        $product->method('getTypeId')->willReturnCallback(static fn (): mixed => $product->getData('type_id'));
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

    /**
     * @return array<string, array{0: string, 1: mixed, 2: mixed, 3: bool, 4?: bool}>
     */
    public static function priceModes(): array
    {
        return [
            'another bundle price type' => ['price_type', '1', '0', false],
            'another bundle price type over the web API' => ['price_type', '1', '0', false, true],
            'the same bundle price type over the web API' => ['price_type', '1', '1', true, true],
            'no bundle price type over the web API' => ['price_type', '1', null, false, true],
            'the same bundle price type' => ['price_type', '1', 1, true],
            'links that start to cost extra' => ['links_purchased_separately', null, '1', false],
            'links that stay included' => ['links_purchased_separately', null, '0', true],
        ];
    }

    #[DataProvider('priceModes')]
    public function testWhatDecidesWhichPricesCountStaysAsStored(
        string $code,
        mixed $stored,
        mixed $sent,
        bool $allowed,
        bool $asCustomAttribute = false
    ): void {
        $with = function (mixed $value, bool $asCustomAttribute = false) use ($code): Product {
            $product = $this->createStub(Product::class);
            $product->method('getId')->willReturn(7);
            $product->method('hasData')->willReturnCallback(
                static fn (string $key): bool => $key === $code && !$asCustomAttribute
            );
            $product->method('getCustomAttribute')->willReturnCallback(
                fn (string $key): ?AttributeInterface => $key === $code && $asCustomAttribute
                    ? $this->createStub(AttributeInterface::class)
                    : null
            );
            $product->method('getData')->willReturnCallback(
                static fn (string $key): mixed => $key === $code ? $value : null
            );

            return $product;
        };
        $repository = $this->createStub(ProductRepositoryInterface::class);
        $repository->method('getById')->willReturn($with($stored));

        if (!$allowed) {
            $this->expectException(AuthorizationException::class);
        }

        $product = $with($sent, $asCustomAttribute);
        $this->assertSame(
            [$product, null],
            $this->plugin($this->createStub(Http::class), false, $repository)->beforeSave($repository, $product)
        );
    }

    /**
     * @return array<string, array{0: string, 1: int[]|null, 2: string, 3: bool, 4?: string, 5?: bool}>
     */
    public static function savedDownloadables(): array
    {
        return [
            'links unchanged' => ['downloadable', [1, 2], '5', true],
            'links not on the product' => ['downloadable', null, '5', true],
            'free link gone' => ['downloadable', [1], '5', true],
            'every link gone' => ['downloadable', [], '5', false],
            'every link gone, all free' => ['downloadable', [], '0', true],
            'made virtual, links still on the product' => ['virtual', [1, 2], '5', false],
            'made simple' => ['simple', [1, 2], '5', false],
            'made configurable' => ['configurable', [1, 2], '5', false],
            'made virtual, all links free' => ['virtual', [1, 2], '0', true],
            'was not downloadable' => ['simple', null, '5', true, 'virtual'],
            'with the price right' => ['virtual', [], '5', true, 'downloadable', true],
        ];
    }

    /**
     * Link 1 has the given price, link 2 is free.
     *
     * @param int[]|null $linkIds the links the saved product carries
     */
    #[DataProvider('savedDownloadables')]
    public function testAFormSaveKeepsTheLinksWithAPrice(
        string $type,
        ?array $linkIds,
        string $price,
        bool $allowed,
        string $storedType = 'downloadable',
        bool $editable = false
    ): void {
        if ($allowed) {
            $this->expectNotToPerformAssertions();
        } else {
            $this->expectException(AuthorizationException::class);
        }

        $products = $this->createStub(ProductRepositoryInterface::class);
        $products->method('getById')->willReturn($this->downloadable($storedType, [1, 2]));
        $product = $this->downloadable($storedType, $linkIds);
        $product->setOrigData('type_id', $storedType);
        $product->setData('type_id', $type);

        $this->plugin($this->createStub(Http::class), $editable, $products, null, [1 => $price, 2 => '0'])
            ->afterProcessProduct($this->createStub(TypeTransitionManager::class), null, $product);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: int[]|null, 2: string, 3: bool, 4?: string, 5?: bool}>
     */
    public static function repositorySaves(): array
    {
        return [
            'no type sent' => [[], null, '5', true],
            'the same type, no links sent' => [['type_id' => 'downloadable'], null, '5', true],
            'the same type, an empty links list' => [['type_id' => 'downloadable'], [], '5', true],
            'made virtual' => [['type_id' => 'virtual'], null, '5', false],
            'made virtual, an empty links list' => [['type_id' => 'virtual'], [], '5', false],
            'made virtual, links sent back' => [['type_id' => 'virtual'], [1, 2], '5', false],
            'made simple' => [['type_id' => 'simple'], null, '5', false],
            'made configurable' => [['type_id' => 'configurable'], null, '5', false],
            'no value as the type' => [['type_id' => null], null, '5', true],
            'an empty type' => [['type_id' => ''], null, '5', true],
            'made virtual, all links free' => [['type_id' => 'virtual'], null, '0', true],
            'was not downloadable' => [['type_id' => 'simple'], null, '5', true, 'virtual'],
            'with the price right' => [['type_id' => 'virtual'], null, '5', true, 'downloadable', true],
        ];
    }

    /**
     * Link 1 has the given price, link 2 is free.
     *
     * @param array<string, mixed> $sent
     * @param int[]|null $linkIds
     */
    #[DataProvider('repositorySaves')]
    public function testARepositorySaveKeepsTheTypeThatSellsPricedLinks(
        array $sent,
        ?array $linkIds,
        string $price,
        bool $allowed,
        string $storedType = 'downloadable',
        bool $editable = false
    ): void {
        if ($allowed) {
            $this->expectNotToPerformAssertions();
        } else {
            $this->expectException(AuthorizationException::class);
        }

        $products = $this->createStub(ProductRepositoryInterface::class);
        $products->method('getById')->willReturn(
            $this->downloadable($storedType, $storedType === 'downloadable' ? [1, 2] : null)
        );
        $product = $this->downloadable($storedType, $linkIds)->setData($sent);

        $this->plugin($this->createStub(Http::class), $editable, $products, null, [1 => $price, 2 => '0'])
            ->beforeSave($products, $product);
    }

    /**
     * @param int[]|null $linkIds
     */
    private function downloadable(string $type, ?array $linkIds): Product
    {
        $links = $linkIds === null
            ? null
            : array_map(static fn (int $id): DataObject => new DataObject(['id' => $id]), $linkIds);
        $extension = new class ($links) extends ProductExtension {
            /** @param DataObject[]|null $links */
            public function __construct(private readonly ?array $links)
            {
            }

            public function getBundleProductOptions(): ?array
            {
                return null;
            }

            public function getDownloadableProductLinks(): ?array
            {
                return $this->links;
            }
        };
        $product = $this->getStubBuilder(Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods([
                'getId',
                'getSku',
                'getStoreId',
                'getTypeId',
                'getExtensionAttributes',
                'getCustomAttribute',
            ])
            ->getStub();
        $product->method('getId')->willReturn(1);
        $product->method('getTypeId')->willReturnCallback(static fn (): mixed => $product->getData('type_id'));
        $product->method('getExtensionAttributes')->willReturn($extension);

        return $product->setData(['type_id' => $type]);
    }

    /**
     * @param array<int, string> $prices by link id
     */
    private function linkPrices(array $prices): ResourceConnection
    {
        $asked = [];
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnCallback(
            static function (string $condition, array $ids) use ($select, &$asked): Select {
                $asked = $ids;

                return $select;
            }
        );
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturnCallback(
            static function () use ($prices, &$asked): array {
                return array_map(
                    static fn (int $id): array => ['link_id' => $id, 'website_id' => '0', 'price' => $prices[$id]],
                    array_values($asked)
                );
            }
        );
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);

        return $resource;
    }

    /**
     * @param array<int, string> $linkPrices by link id
     */
    private function plugin(
        Http $request,
        bool $editable,
        ?ProductRepositoryInterface $products = null,
        ?PricedBundleItems $pricedItems = null,
        array $linkPrices = []
    ): ProtectProductPriceRows {
        $guard = $this->createStub(FieldAclGuard::class);
        $guard->method('isEditable')->willReturn($editable);
        $user = $this->createStub(ActingUser::class);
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
            new CustomOptionPriceCheck(new PriceRows(), $this->createStub(ResourceConnection::class)),
            new DownloadableLinkPriceCheck($guard, $user, $this->linkPrices($linkPrices))
        );
    }
}
