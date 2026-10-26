<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Block;

use Magento\Catalog\Model\Product;
use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Template;
use Nebula\Form\Block\EavForm;
use Nebula\Theme\ViewModel\NewDates;
use PHPUnit\Framework\TestCase;

/**
 * "Set Product as New" at store view posts core's `use_default` flag for each date (Siteation/Nebula-Admin#411).
 *
 * The row is a custom renderer, so the generic "Use Default Value" box never reached it. Core posts
 * `use_default[news_from_date]` and `[news_to_date]`; without them an untouched store-view save wrote a
 * `news_to_date = NULL` row at that store view, and core wrote none.
 */
class NewDatesUseDefaultTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/eav/snippet/new_dates.phtml';

    public function testEachDateCarriesItsOwnUseDefaultAtStoreView(): void
    {
        $html = $this->render(['news_from_date' => true, 'news_to_date' => false]);

        self::assertStringContainsString('nebulaField_checkbox({"fieldName":"use_default[news_from_date]","value":true})', $html);
        self::assertStringContainsString('nebulaField_checkbox({"fieldName":"use_default[news_to_date]","value":false})', $html);
    }

    public function testNoFlagWhereCoreOffersNone(): void
    {
        self::assertStringNotContainsString('use_default', $this->render(['news_from_date' => null, 'news_to_date' => null]));
    }

    /** The owner ruled out hidden inputs carrying product data: the flag is a visible checkbox's model. */
    public function testTheFlagIsAVisibleControl(): void
    {
        $html = $this->render(['news_from_date' => true, 'news_to_date' => true]);

        self::assertStringNotContainsString('type="hidden"', $html);
        self::assertSame(2, substr_count($html, 'type="checkbox"'));
    }

    /**
     * @param array<string, bool|null> $inherits
     * @return string
     */
    private function render(array $inherits): string
    {
        $viewModel = $this->createStub(NewDates::class);
        $viewModel->method('inheritsDefault')->willReturnCallback(static fn ($form, string $code) => $inherits[$code] ?? null);
        $block = $this->createStub(Template::class);
        $block->method('getData')->willReturnMap([
            ['view_model', null, $viewModel],
            ['entity', null, $this->createStub(Product::class)],
            ['form_block', null, $this->createStub(EavForm::class)],
        ]);
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnCallback(static fn ($v) => (string) $v);
        $escaper->method('escapeHtmlAttr')->willReturnCallback(static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES));

        ob_start();
        try {
            (static function (Template $block, Escaper $escaper): void {
                include self::TEMPLATE;
            })($block, $escaper);
        } finally {
            $html = (string) ob_get_clean();
        }

        return html_entity_decode($html, ENT_QUOTES);
    }
}
