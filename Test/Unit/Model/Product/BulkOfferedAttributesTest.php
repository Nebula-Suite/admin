<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product;

use Magento\Catalog\Helper\Product\Edit\Action\Attribute as AttributeHelper;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute as ProductAttribute;
use Magento\Eav\Model\ResourceModel\Entity\Attribute\Collection as AttributeCollection;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\Product\BulkOfferedAttributes;

/**
 * This list is the single gate for bulk attribute editing: the form renders
 * it and the save controller accepts only what it contains. Finding 1 of the
 * PR 354 review was two lists with different filters, which let a crafted POST
 * write a held-out media attribute and made invisible system attributes
 * editable. These tests pin the filter so the two cannot diverge again.
 */
final class BulkOfferedAttributesTest extends TestCase
{
    /**
     * @param array<int, array{code: string, input: string, visible: int}> $rows
     */
    private function offered(array $rows): BulkOfferedAttributes
    {
        $attributes = [];
        foreach ($rows as $row) {
            $attr = $this->createStub(ProductAttribute::class);
            $attr->method('getAttributeCode')->willReturn($row['code']);
            $attr->method('getFrontendInput')->willReturn($row['input']);
            $attr->method('getData')->willReturnCallback(
                static fn (string $k = '') => $k === 'is_visible' ? $row['visible'] : null
            );
            $attributes[] = $attr;
        }

        $collection = $this->createStub(AttributeCollection::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator($attributes));

        $helper = $this->createStub(AttributeHelper::class);
        $helper->method('getAttributes')->willReturn($collection);

        return new BulkOfferedAttributes($helper);
    }

    public function testAVisibleEditableAttributeIsOffered(): void
    {
        $offered = $this->offered([['code' => 'color', 'input' => 'select', 'visible' => 1]]);

        self::assertArrayHasKey('color', $offered->all());
        self::assertNotNull($offered->byCode('color'));
    }

    public function testAnInvisibleSystemAttributeIsNotOffered(): void
    {
        $offered = $this->offered([
            ['code' => 'color', 'input' => 'select', 'visible' => 1],
            ['code' => 'url_path', 'input' => 'text', 'visible' => 0],
        ]);

        self::assertArrayHasKey('color', $offered->all());
        self::assertArrayNotHasKey('url_path', $offered->all());
        self::assertNull($offered->byCode('url_path'));
    }

    public function testMediaImageAndGalleryAreHeldOut(): void
    {
        $offered = $this->offered([
            ['code' => 'small_image', 'input' => 'media_image', 'visible' => 1],
            ['code' => 'media_gallery', 'input' => 'gallery', 'visible' => 1],
            ['code' => 'name', 'input' => 'text', 'visible' => 1],
        ]);

        self::assertSame(['name'], array_keys($offered->all()));
    }
}
