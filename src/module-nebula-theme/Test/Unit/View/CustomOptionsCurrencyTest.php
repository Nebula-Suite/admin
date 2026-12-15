<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\View;

use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Nebula\Component\Block\BaseCurrency;
use PHPUnit\Framework\TestCase;

/**
 * The custom options card prints the base currency of the product's store in front of a price.
 */
class CustomOptionsCurrencyTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/eav/snippet/custom_options.phtml';

    public function testPricesUseTheBaseCurrencySymbolOfTheProductsStore(): void
    {
        $storeId = null;
        $html = $this->render('€', 4, $storeId);

        self::assertSame(4, $storeId);
        self::assertStringContainsString("x-text=\"'\\u20AC' + parseFloat(opt.price).toFixed(2)\"", $html);
        self::assertStringContainsString("x-text=\"'\\u20AC' + (val.price ? parseFloat(val.price) : 0).toFixed(2)\"", $html);
        self::assertStringNotContainsString("'$'", $html);
        self::assertStringNotContainsString("'$0.00'", $html);
    }

    /**
     * @param int|null $askedStoreId filled with the store id the template asked the symbol for
     * @return string the rendered template
     */
    private function render(string $symbol, int $entityStoreId, ?int &$askedStoreId): string
    {
        $currency = $this->createStub(BaseCurrency::class);
        $currency->method('getSymbol')->willReturnCallback(
            static function (?int $storeId = null) use ($symbol, &$askedStoreId): string {
                $askedStoreId = $storeId;

                return $symbol;
            }
        );
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('createBlock')->willReturn($currency);

        $entity = new class ($entityStoreId) {
            public function __construct(private readonly int $storeId)
            {
            }

            public function getStoreId(): int
            {
                return $this->storeId;
            }

            public function __call(string $method, array $arguments): mixed
            {
                return null;
            }
        };

        $data = ['entity' => $entity, 'form_block' => null];
        $block = $this->createStub(Template::class);
        $block->method('getLayout')->willReturn($layout);
        $block->method('getData')->willReturnCallback(static fn ($key = '') => $data[$key] ?? null);
        // The real escaper would reach for the ObjectManager to resolve inline translation.
        $escaper = new class extends Escaper {
            public function escapeHtml($data, $allowedTags = null): string
            {
                return htmlspecialchars((string) $data);
            }

            public function escapeHtmlAttr($string, $escapeSingleQuote = true): string
            {
                return htmlspecialchars((string) $string);
            }
        };

        ob_start();
        try {
            (function () use ($block, $escaper): void {
                include self::TEMPLATE;
            })();
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }
}
