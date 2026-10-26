<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\OrderCreate\Configure;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use Nebula\Theme\Model\OrderCreate\Configure\ProductConfiguration;
use Nebula\Theme\Model\OrderCreate\Configure\SectionInterface;
use PHPUnit\Framework\TestCase;

/**
 * Each product gets the sections that apply to it, in pool order, loaded in the quote's store; a product that no
 * longer exists is left out rather than failing the whole dialog.
 */
class ProductConfigurationTest extends TestCase
{
    public function testEachProductGetsTheSectionsThatApplyInPoolOrder(): void
    {
        $described = $this->configuration()->describe([24, 68, 68, 999], $this->store());

        self::assertSame(['24', '68'], array_column($described, 'id'));
        self::assertSame([], $described[0]['sections']);
        self::assertSame([['kind' => 'configurable'], ['kind' => 'custom_options']], $described[1]['sections']);
    }

    private function configuration(): ProductConfiguration
    {
        $repository = $this->createStub(ProductRepositoryInterface::class);
        $repository->method('getById')->willReturnCallback(function (int $id, bool $edit, int $storeId): Product {
            self::assertSame(3, $storeId);
            if ($id === 999) {
                throw new NoSuchEntityException();
            }
            $product = $this->createStub(Product::class);
            $product->method('getId')->willReturn($id);
            $product->method('getTypeId')->willReturn($id === 68 ? 'configurable' : 'simple');

            return $product;
        });

        return new ProductConfiguration($repository, [
            'configurable' => $this->section('configurable', static fn (Product $p): bool => $p->getTypeId() === 'configurable'),
            'custom_options' => $this->section('custom_options', static fn (Product $p): bool => (int) $p->getId() === 68),
        ]);
    }

    /**
     * @param string $kind
     * @param callable(\Magento\Catalog\Model\Product): bool $applies
     * @return \Nebula\Theme\Model\OrderCreate\Configure\SectionInterface
     */
    private function section(string $kind, callable $applies): SectionInterface
    {
        $section = $this->createStub(SectionInterface::class);
        $section->method('describe')->willReturnCallback(
            static fn (Product $p): ?array => $applies($p) ? ['kind' => $kind] : null
        );

        return $section;
    }

    private function store(): StoreInterface
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(3);

        return $store;
    }
}
