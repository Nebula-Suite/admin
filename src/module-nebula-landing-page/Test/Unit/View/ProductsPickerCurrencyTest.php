<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\View;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Nebula\Component\Block\BaseCurrency;
use Nebula\LandingPage\ViewModel\PageProducts;
use PHPUnit\Framework\TestCase;

/**
 * The landing page picker prints the store's base currency in front of a price.
 */
class ProductsPickerCurrencyTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/snippet/products.phtml';

    public function testThePriceColumnAndTheSearchResultsUseTheBaseCurrencySymbol(): void
    {
        $data = $this->render('€');

        self::assertSame('€', $data['result_display']['trailing_prefix']);
        self::assertSame('€', $data['columns'][3]['prefix']);
    }

    /**
     * @return array<string, mixed> the data the template handed to the selection component
     */
    private function render(string $symbol): array
    {
        $currency = $this->createStub(BaseCurrency::class);
        $currency->method('getSymbol')->willReturn($symbol);
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('createBlock')->willReturn($currency);

        $viewModel = $this->createStub(PageProducts::class);
        $viewModel->method('getSelectedProducts')->willReturn([]);

        $empty = tempnam(sys_get_temp_dir(), 'selection');
        file_put_contents($empty, '<?php');

        $data = ['view_model' => $viewModel];
        $block = $this->createStub(Template::class);
        $block->method('getLayout')->willReturn($layout);
        $block->method('getUrl')->willReturn('');
        $block->method('getTemplateFile')->willReturn($empty);
        $block->method('getData')->willReturnCallback(static fn ($key = '') => $data[$key] ?? null);
        $block->method('setData')->willReturnCallback(
            static function ($key, $value = null) use (&$data, $block) {
                $data[$key] = $value;

                return $block;
            }
        );

        try {
            (function () use ($block): void {
                include self::TEMPLATE;
            })();
        } finally {
            unlink($empty);
        }

        return $data;
    }
}
