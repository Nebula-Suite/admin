<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\View;

use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Template;
use Nebula\Theme\ViewModel\SeoPreview;
use PHPUnit\Framework\TestCase;

/**
 * The Google preview's star rating is a sample, so an entity that never earns stars must be able to drop it.
 */
class SeoPreviewRatingTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/eav/snippet/seo_preview.phtml';

    public function testTheRatingShowsByDefault(): void
    {
        self::assertStringContainsString('nebula-serp__star', $this->render([]));
    }

    public function testASectionCanTurnTheRatingOff(): void
    {
        $html = $this->render(['show_rating' => false]);

        self::assertStringNotContainsString('nebula-serp__star', $html);
        self::assertStringNotContainsString('Rating:', $html);
    }

    /**
     * @param array<string, mixed> $section
     * @return string
     */
    private function render(array $section): string
    {
        $viewModel = $this->createStub(SeoPreview::class);
        $viewModel->method('getBaseUrl')->willReturn('https://shop.test');
        $viewModel->method('getUrlSuffix')->willReturn('');

        $block = $this->createStub(Template::class);
        $block->method('getData')->willReturnMap([
            ['view_model', null, $viewModel],
            ['entity', null, null],
            ['entity_data', null, []],
            ['section', null, $section + ['entity_type' => 'nebula_landing_page']],
        ]);

        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);
        $escaper->method('escapeHtmlAttr')->willReturnArgument(0);
        $escaper->method('escapeJs')->willReturnArgument(0);
        $escaper->method('escapeUrl')->willReturnArgument(0);

        return (static function (Template $block, Escaper $escaper): string {
            ob_start();
            include self::TEMPLATE;

            return (string) ob_get_clean();
        })($block, $escaper);
    }
}
