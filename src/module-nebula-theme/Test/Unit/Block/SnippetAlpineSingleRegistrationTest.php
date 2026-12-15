<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Block;

use PHPUnit\Framework\TestCase;

/**
 * These components live in the catalog-product TS bundle only. An inline copy in the template registers the
 * same Alpine name, and whichever registers last runs: the stock fields inline copy silently overrode the TS
 * one until the single registration landed. `snippet-registration-names.test.ts` pins that the bundle registers
 * the names asserted here.
 */
class SnippetAlpineSingleRegistrationTest extends TestCase
{
    private const TEMPLATES = __DIR__ . '/../../../view/adminhtml/templates/';

    /**
     * @return array<string, array{string, string}>
     */
    public static function snippets(): array
    {
        return [
            'gallery' => ['eav/snippet/media_gallery.phtml', 'nebulaMediaGallery'],
            'stock fields' => ['eav/snippet/stock_fields.phtml', 'nebulaStockFields'],
            'tier prices' => ['eav/snippet/tier_prices.phtml', 'nebulaTierPrices'],
            'attribute options' => ['snippet/attribute_options.phtml', 'nebulaAttributeOptions'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('snippets')]
    public function testTemplateUsesTheComponentWithoutRegisteringIt(string $template, string $component): void
    {
        $source = (string) file_get_contents(self::TEMPLATES . $template);

        self::assertStringContainsString('x-data="' . $component . '(', $source);
        self::assertStringNotContainsString('Alpine.data(', $source);
    }
}
