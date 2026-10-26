<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Plugin\Catalog;

use Magento\Catalog\Model\ResourceModel\Product\MediaGalleryValue;
use Magento\Framework\App\RequestInterface;
use Nebula\Theme\Plugin\Catalog\SkipInheritedGalleryStoreValues;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Core saves an all NULL store gallery row for every untouched image on a store view save.
 */
class SkipInheritedGalleryStoreValuesTest extends TestCase
{
    private const INHERITED = ['value_id' => 7, 'store_id' => 1, 'label' => null, 'position' => null, 'disabled' => null];

    public function testAnUntouchedImageAtAStoreViewInsertsNoRow(): void
    {
        self::assertFalse($this->saves('catalog_product_form', self::INHERITED));
    }

    /**
     * @return array<string, array{0: string|null, 1: array<string, mixed>}>
     */
    public static function writtenRows(): array
    {
        return [
            'an edited label' => ['catalog_product_form', ['label' => 'Front'] + self::INHERITED],
            'a cleared label' => ['catalog_product_form', ['label' => ''] + self::INHERITED],
            'a hidden image' => ['catalog_product_form', ['disabled' => 1] + self::INHERITED],
            'a moved image' => ['catalog_product_form', ['position' => 2] + self::INHERITED],
            'an existing row' => ['catalog_product_form', ['record_id' => 3] + self::INHERITED],
            'the default scope' => ['catalog_product_form', ['store_id' => 0] + self::INHERITED],
            'core\'s form, the API and imports' => [null, self::INHERITED],
        ];
    }

    /**
     * @param string|null $formId
     * @param array<string, mixed> $data
     */
    #[DataProvider('writtenRows')]
    public function testEveryOtherRowIsSaved(?string $formId, array $data): void
    {
        self::assertTrue($this->saves($formId, $data));
    }

    /**
     * @param string|null $formId
     * @param array<string, mixed> $data
     * @return bool whether core's save ran
     */
    private function saves(?string $formId, array $data): bool
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnMap([['nebula_form_id', null, $formId]]);

        $saved = false;
        (new SkipInheritedGalleryStoreValues($request))->aroundSaveGalleryStoreValue(
            $this->createStub(MediaGalleryValue::class),
            static function () use (&$saved): void {
                $saved = true;
            },
            $data
        );

        return $saved;
    }
}
