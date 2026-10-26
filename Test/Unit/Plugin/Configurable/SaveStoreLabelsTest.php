<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Plugin\Configurable;

use Magento\Catalog\Model\Product;
use Magento\ConfigurableProduct\Model\Product\SaveHandler;
use Magento\Framework\App\RequestInterface;
use Nebula\Theme\Model\Product\SuperAttributeStoreLabels;
use Nebula\Theme\Plugin\Configurable\SaveStoreLabels;
use PHPUnit\Framework\TestCase;

/**
 * Core's product save writes a changed option label to store 0, so a store view's label is written
 * here instead: set when the store view has its own, cleared when it follows the default.
 */
class SaveStoreLabelsTest extends TestCase
{
    /** @var list<array{int, int, string|null}> attribute id, store id, label */
    private array $saved = [];

    public function testAStoreViewLabelIsWrittenAndUseDefaultClearsIt(): void
    {
        $this->saveWith([
            'store' => 1,
            'id' => 68,
            'nebula_sections' => ['configurable'],
            'product' => ['configurable_attributes_data' => [
                93 => ['label' => 'Color', 'store_label' => 'Farbe', 'use_default' => '0'],
                145 => ['label' => 'Size', 'store_label' => 'Size', 'use_default' => '1'],
            ]],
        ]);

        self::assertSame([[93, 1, 'Farbe'], [145, 1, null]], $this->saved);
    }

    public function testTheDefaultScopeIsLeftToCore(): void
    {
        $this->saveWith(['store' => 0, 'id' => 68, 'nebula_sections' => ['configurable'], 'product' => ['configurable_attributes_data' => [
            93 => ['label' => 'Colour', 'use_default' => '0'],
        ]]]);

        self::assertSame([], $this->saved);
    }

    public function testWithoutTheEditorsMarkerNothingIsWritten(): void
    {
        $this->saveWith(['store' => 1, 'id' => 68, 'product' => ['configurable_attributes_data' => [
            93 => ['store_label' => 'Farbe', 'use_default' => '0'],
        ]]]);

        self::assertSame([], $this->saved);
    }

    public function testAnotherProductSavedInTheSameRequestIsNotTouched(): void
    {
        $this->saveWith(['store' => 1, 'id' => 68, 'nebula_sections' => ['configurable'], 'product' => ['configurable_attributes_data' => [
            93 => ['store_label' => 'Farbe', 'use_default' => '0'],
        ]]], 2053);

        self::assertSame([], $this->saved);
    }

    /**
     * @param array<string, mixed> $params
     * @param int $savedId
     * @return void
     */
    private function saveWith(array $params, int $savedId = 68): void
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
        );
        $labels = $this->createStub(SuperAttributeStoreLabels::class);
        $labels->method('save')->willReturnCallback(function ($product, int $attributeId, int $storeId, ?string $label): void {
            $this->saved[] = [$attributeId, $storeId, $label];
        });
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn((string) $savedId);

        (new SaveStoreLabels($request, $labels))->afterExecute($this->createStub(SaveHandler::class), $product);
    }
}
