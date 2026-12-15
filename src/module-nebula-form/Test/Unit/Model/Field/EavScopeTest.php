<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\Model\Field;

use Magento\Catalog\Api\Data\CategoryInterface;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Attribute\ScopeOverriddenValue;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Framework\DataObject;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Form\Model\Field\EavScope;
use PHPUnit\Framework\TestCase;

/**
 * Core's scope label and "Use Default Value" state for a product field
 * (Eav modifier getScopeLabel, canDisplayUseDefault, addUseDefaultValueCheckbox).
 */
class EavScopeTest extends TestCase
{
    /**
     * @param array<string, true> $storeValues attribute codes the store view overrides
     */
    private function scope(array $storeValues = [], bool $singleStore = false): EavScope
    {
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('isSingleStoreMode')->willReturn($singleStore);

        $overridden = $this->createStub(ScopeOverriddenValue::class);
        $overridden->method('containsValue')->willReturnCallback(
            static function (string $type, $entity, string $code, $storeId) use ($storeValues): bool {
                self::assertContains($type, [ProductInterface::class, CategoryInterface::class]);

                return (int) $storeId !== 0 && isset($storeValues[$code]);
            }
        );

        return new EavScope($storeManager, $overridden);
    }

    private function attribute(string $code, string $scope): Attribute
    {
        $attribute = $this->createStub(Attribute::class);
        $attribute->method('getAttributeCode')->willReturn($code);
        $attribute->method('getScope')->willReturn($scope);

        return $attribute;
    }

    /**
     * @param list<string> $locked
     */
    private function product(?int $id, int $storeId, array $locked = []): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn($id);
        $product->method('getStoreId')->willReturn($storeId);
        $product->method('isLockedAttribute')->willReturnCallback(
            static fn (string $code): bool => in_array($code, $locked, true)
        );

        return $product;
    }

    public function testEachScopeHasCoresLabel(): void
    {
        $scope = $this->scope();

        self::assertSame('[GLOBAL]', $scope->label('catalog_product', $this->attribute('sku', 'global')));
        self::assertSame('[WEBSITE]', $scope->label('catalog_product', $this->attribute('status', 'website')));
        self::assertSame('[STORE VIEW]', $scope->label('catalog_product', $this->attribute('name', 'store')));
    }

    public function testSingleStoreModeShowsNoLabel(): void
    {
        self::assertSame('', $this->scope([], true)->label('catalog_product', $this->attribute('name', 'store')));
    }

    private function category(?int $id, int $storeId): Category
    {
        $category = $this->createStub(Category::class);
        $category->method('getId')->willReturn($id);
        $category->method('getStoreId')->willReturn($storeId);

        return $category;
    }

    public function testACategoryHasNoScopeLabel(): void
    {
        self::assertSame('', $this->scope()->label('catalog_category', $this->attribute('name', 'store')));
    }

    public function testACategoryStoreViewFieldInheritsUnlessItHasItsOwnValue(): void
    {
        $attribute = $this->attribute('name', 'store');

        self::assertTrue($this->scope()->inheritsDefault('catalog_category', $this->category(5, 1), $attribute));
        self::assertFalse(
            $this->scope(['name' => true])->inheritsDefault('catalog_category', $this->category(5, 1), $attribute)
        );
    }

    public function testACategoryAtTheDefaultScopeOrGlobalOrNewHasNothingToInherit(): void
    {
        $scope = $this->scope();

        self::assertNull($scope->inheritsDefault('catalog_category', $this->category(5, 0), $this->attribute('name', 'store')));
        self::assertNull($scope->inheritsDefault('catalog_category', $this->category(null, 1), $this->attribute('name', 'store')));
        self::assertNull($scope->inheritsDefault('catalog_category', $this->category(5, 1), $this->attribute('url_path', 'global')));
    }

    public function testACategorySettingWithItsOwnUseConfigIsLeftAlone(): void
    {
        self::assertNull(
            $this->scope()->inheritsDefault('catalog_category', $this->category(5, 1), $this->attribute('default_sort_by', 'store'))
        );
    }

    public function testAStoreViewFieldWithoutItsOwnValueInherits(): void
    {
        self::assertTrue(
            $this->scope()->inheritsDefault('catalog_product', $this->product(5, 1), $this->attribute('name', 'store'))
        );
    }

    public function testAStoreViewFieldWithItsOwnValueDoesNotInherit(): void
    {
        self::assertFalse(
            $this->scope(['name' => true])
                ->inheritsDefault('catalog_product', $this->product(5, 1), $this->attribute('name', 'store'))
        );
    }

    public function testAWebsiteFieldOffersUseDefaultToo(): void
    {
        self::assertTrue(
            $this->scope()->inheritsDefault('catalog_product', $this->product(5, 1), $this->attribute('status', 'website'))
        );
    }

    public function testAGlobalFieldHasNothingToInherit(): void
    {
        self::assertNull(
            $this->scope()->inheritsDefault('catalog_product', $this->product(5, 1), $this->attribute('sku', 'global'))
        );
    }

    public function testTheDefaultScopeHasNothingToInherit(): void
    {
        self::assertNull(
            $this->scope()->inheritsDefault('catalog_product', $this->product(5, 0), $this->attribute('name', 'store'))
        );
    }

    public function testANewProductHasNothingToInherit(): void
    {
        self::assertNull(
            $this->scope()->inheritsDefault('catalog_product', $this->product(null, 1), $this->attribute('name', 'store'))
        );
    }

    public function testALockedAttributeOffersNoCheckbox(): void
    {
        self::assertNull(
            $this->scope()->inheritsDefault(
                'catalog_product',
                $this->product(5, 1, ['name']),
                $this->attribute('name', 'store')
            )
        );
    }

    public function testAnEntityThatIsNotAProductIsLeftAlone(): void
    {
        self::assertNull(
            $this->scope()->inheritsDefault('catalog_product', new DataObject(['id' => 5]), $this->attribute('name', 'store'))
        );
    }
}
