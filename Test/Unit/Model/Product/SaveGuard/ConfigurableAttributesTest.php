<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product\SaveGuard;

use Magento\Catalog\Model\Product;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Nebula\Theme\Model\Product\SaveGuard\ConfigurableAttributes;
use PHPUnit\Framework\TestCase;

class ConfigurableAttributesTest extends TestCase
{
    use PostBackedRequest;

    public function testMissingOptionAttributesAreFilledInTheShapeCoresFormPosts(): void
    {
        (new ConfigurableAttributes())->preserve(
            $this->configurable(),
            $this->request(['product' => ['name' => 'Hoodie'], 'attributes' => ['93']])
        );

        self::assertSame('Hoodie', $this->post['product']['name']);
        self::assertSame([
            93 => [
                'attribute_id' => 93,
                'code' => 'color',
                'label' => 'Color',
                'position' => 1,
                'values' => [['value_index' => 50], ['value_index' => 57]],
            ],
        ], $this->post['product']['configurable_attributes_data']);
        self::assertSame('[516,548]', $this->post['associated_product_ids_serialized']);
        self::assertSame(['93'], $this->post['attributes']);
    }

    public function testPostedOptionAttributesAndChildrenAreTakenAsSent(): void
    {
        (new ConfigurableAttributes())->preserve($this->configurable(), $this->request([
            'product' => ['configurable_attributes_data' => []],
            'associated_product_ids_serialized' => '[]',
            'attributes' => ['93'],
        ]));

        self::assertSame([], $this->post['product']['configurable_attributes_data']);
        self::assertSame('[]', $this->post['associated_product_ids_serialized']);
    }

    private function configurable(): Product
    {
        $type = $this->createStub(Configurable::class);
        $type->method('getConfigurableAttributesAsArray')->willReturn([
            93 => [
                'attribute_id' => 93,
                'attribute_code' => 'color',
                'label' => 'Color',
                'position' => 1,
                'values' => [['value_index' => 50, 'label' => 'Gray'], ['value_index' => 57, 'label' => 'Purple']],
            ],
        ]);
        $type->method('getUsedProductIds')->willReturn(['516', '548']);

        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn(Configurable::TYPE_CODE);
        $product->method('getTypeInstance')->willReturn($type);

        return $product;
    }
}
