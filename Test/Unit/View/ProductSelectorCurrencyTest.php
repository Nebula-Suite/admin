<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\View;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Nebula\Component\Block\BaseCurrency;
use PHPUnit\Framework\TestCase;

/**
 * The picker prints the store's base currency in front of a price, not a dollar sign.
 */
class ProductSelectorCurrencyTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/snippet/product_selector.phtml';
    /** A quoted dollar sign or dollar amount, as a PHP array value or inside an Alpine expression. */
    private const HARDCODED_DOLLAR = '/[\'"]\$(?:\d+(?:\.\d+)?)?[\'"]/';
    private const TEMPLATES_ROOT = __DIR__ . '/../../../../';

    public function testThePriceColumnAndTheSearchResultsUseTheBaseCurrencySymbol(): void
    {
        $data = $this->render('€');

        self::assertSame('€', $data['result_display']['trailing_prefix']);
        self::assertSame('€', $data['columns'][3]['prefix']);
    }

    public function testNoAdminTemplateHardcodesADollarPrefix(): void
    {
        $offenders = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::TEMPLATES_ROOT, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'phtml' || !str_contains($file->getPathname(), '/view/adminhtml/')) {
                continue;
            }
            if (preg_match(self::HARDCODED_DOLLAR, (string) file_get_contents($file->getPathname()))) {
                $offenders[] = $file->getPathname();
            }
        }

        self::assertSame([], $offenders);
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

        $empty = tempnam(sys_get_temp_dir(), 'selection');
        file_put_contents($empty, '<?php');

        $data = [];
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
