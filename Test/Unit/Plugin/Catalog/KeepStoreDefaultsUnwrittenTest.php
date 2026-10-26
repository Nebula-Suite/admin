<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Plugin\Catalog;

use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper\AttributeFilter;
use Magento\Catalog\Model\Attribute\ScopeOverriddenValue;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Framework\App\RequestInterface;
use Nebula\Theme\Plugin\Catalog\KeepStoreDefaultsUnwritten;
use PHPUnit\Framework\TestCase;

/**
 * Core sets a system varchar left on "Use Default Value" to its default instead of `false`, writing a store row
 * equal to the default (`options_container = container2`) on an untouched store view save.
 */
class KeepStoreDefaultsUnwrittenTest extends TestCase
{
    public function testAnAttributeOnUseDefaultWritesNoStoreRowFromTheNebulaForm(): void
    {
        $result = $this->filter('catalog_product_form', [
            'options_container' => 'container2',
            'meta_title' => 'Typed at store view',
            'status' => null,
        ], ['options_container' => '1', 'meta_title' => '0', 'status' => '1']);

        self::assertFalse($result['options_container'], 'false deletes the store row; the default applies');
        self::assertSame('Typed at store view', $result['meta_title'], 'an edit at store view is still written');
        self::assertNull($result['status'], 'core already handles numeric types');
    }

    public function testCoresFormTheApiAndImportsKeepCoresRules(): void
    {
        $result = $this->filter(null, ['options_container' => 'container2'], ['options_container' => '1']);

        self::assertSame('container2', $result['options_container']);
    }

    public function testAnInheritedRoleLabelWritesNoStoreRowAtAStoreView(): void
    {
        $result = $this->filter('catalog_product_form', ['name' => false], ['name' => '1'], 1, ['small_image_label']);

        self::assertFalse($result['image_label'], 'inherited, so false: the EAV save inserts nothing');
        self::assertArrayNotHasKey('small_image_label', $result, 'the store has its own label, left as loaded');
        self::assertFalse($result['thumbnail_label']);
    }

    public function testRoleLabelsAreLeftAloneAtTheDefaultScopeAndFromCoresForm(): void
    {
        self::assertArrayNotHasKey('image_label', $this->filter('catalog_product_form', [], [], 0));
        self::assertArrayNotHasKey('image_label', $this->filter(null, [], [], 1));
    }

    /**
     * @param string|null $formId
     * @param array<string, mixed> $coreResult
     * @param array<string, string> $useDefaults
     * @param int $storeId
     * @param string[] $storeLabels role labels with a row at that store
     * @return array<string, mixed>
     */
    private function filter(
        ?string $formId,
        array $coreResult,
        array $useDefaults,
        int $storeId = 0,
        array $storeLabels = []
    ): array {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnMap([['nebula_form_id', null, $formId]]);

        $attributes = [];
        $types = ['options_container' => 'varchar', 'meta_title' => 'varchar', 'status' => 'int',
            'image_label' => 'varchar', 'small_image_label' => 'varchar', 'thumbnail_label' => 'varchar'];
        foreach ($types as $code => $type) {
            $attribute = $this->createStub(Attribute::class);
            $attribute->method('getBackendType')->willReturn($type);
            $attributes[$code] = $attribute;
        }
        $product = $this->createStub(Product::class);
        $product->method('getAttributes')->willReturn($attributes);
        $product->method('getStoreId')->willReturn($storeId);

        $scopeValues = $this->createStub(ScopeOverriddenValue::class);
        $scopeValues->method('containsValue')->willReturnCallback(
            static fn ($type, $entity, string $code): bool => in_array($code, $storeLabels, true)
        );

        return (new KeepStoreDefaultsUnwritten($request, $scopeValues))->afterPrepareProductAttributes(
            $this->createStub(AttributeFilter::class),
            $coreResult,
            $product,
            $coreResult,
            $useDefaults
        );
    }
}
