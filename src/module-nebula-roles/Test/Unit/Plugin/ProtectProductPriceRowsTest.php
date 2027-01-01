<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Plugin;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Form\Model\Field\FieldAclGuard;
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

    private function plugin(Http $request, bool $editable): ProtectProductPriceRows
    {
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
            $this->createStub(ProductRepositoryInterface::class),
            $user,
            $stores,
            $request,
            new PriceRows()
        );
    }
}
