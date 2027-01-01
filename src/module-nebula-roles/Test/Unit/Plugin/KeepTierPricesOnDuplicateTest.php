<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Plugin;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Backend\Tierprice;
use Magento\Catalog\Model\Product\Copier;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Nebula\Roles\Plugin\KeepTierPricesOnDuplicate;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class KeepTierPricesOnDuplicateTest extends TestCase
{
    #[TestWith([false, 1])]
    #[TestWith([true, 0])]
    public function testOnlyMissingTierPricesAreLoaded(bool $present, int $loads): void
    {
        $backend = $this->createMock(Tierprice::class);
        $attribute = $this->createStub(Attribute::class);
        $attribute->method('getBackend')->willReturn($backend);
        $resource = $this->createStub(ProductResource::class);
        $resource->method('getAttribute')->willReturn($attribute);
        $product = $this->createStub(Product::class);
        $product->method('hasData')->willReturn($present);
        $product->method('getResource')->willReturn($resource);

        $backend->expects($this->exactly($loads))->method('afterLoad')->with($product);

        (new KeepTierPricesOnDuplicate())->beforeCopy($this->createStub(Copier::class), $product);
    }
}
