<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Block;

use Magento\Backend\Block\Widget\Form;
use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Nebula\Theme\ViewModel\GroupedProducts;
use PHPUnit\Framework\TestCase;

/**
 * The grouped section is the one product type section rendered by a template rather than a
 * TypeScript builder, so its save-guard marker has no builder test pinning it. Without the marker
 * the guard restores the stored children, and emptying a group never deletes anything.
 */
class GroupedProductsSnippetTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/eav/snippet/grouped_products.phtml';

    public function testTheSectionTellsTheSaveGuardItRendered(): void
    {
        $markers = [];
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="utf-8"?><div>' . $this->render() . '</div>', LIBXML_NOERROR);
        foreach ($document->getElementsByTagName('input') as $input) {
            if ($input->getAttribute('name') === 'nebula_sections[]') {
                $markers[] = $input->getAttribute('value');
            }
        }

        self::assertSame(['grouped'], $markers);
    }

    /**
     * Renders the snippet with an empty group, the case the marker exists for.
     *
     * @return string the snippet's HTML
     */
    private function render(): string
    {
        $viewModel = $this->createStub(GroupedProducts::class);
        $viewModel->method('getCurrencySymbol')->willReturn('$');
        $viewModel->method('getChildren')->willReturn([]);

        $picker = $this->createStub(Template::class);
        $picker->method('toHtml')->willReturn('');
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('createBlock')->willReturn($picker);
        $formBlock = $this->createStub(Form::class);
        $formBlock->method('getLayout')->willReturn($layout);

        $block = $this->createStub(Template::class);
        $block->method('getData')->willReturnMap([
            ['view_model', null, $viewModel],
            ['entity', null, null],
            ['form_block', null, $formBlock],
        ]);
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);

        ob_start();
        try {
            (static function (Template $block, Escaper $escaper): void {
                include self::TEMPLATE;
            })($block, $escaper);
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }
}
