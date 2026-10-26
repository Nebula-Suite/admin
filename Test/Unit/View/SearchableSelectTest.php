<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\View;

use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\TestCase;

/**
 * The searchable select splits "Title (identifier)" labels and picks in a side panel, not radios.
 */
class SearchableSelectTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/snippet/searchable_select.phtml';

    public function testTheTitleIsSplitFromTheIdentifierAndThePickerIsAPanel(): void
    {
        $html = $this->render([
            ['value' => 'a', 'label' => 'Spring Promo (grid_promo_spring)'],
            ['value' => 'b', 'label' => 'Plain label'],
        ]);

        self::assertStringContainsString('&quot;title&quot;:&quot;Spring Promo&quot;', $html);
        self::assertStringContainsString('&quot;meta&quot;:&quot;grid_promo_spring&quot;', $html);
        self::assertStringContainsString('&quot;title&quot;:&quot;Plain label&quot;,&quot;meta&quot;:&quot;&quot;', $html);
        self::assertStringContainsString('<dialog', $html);
        self::assertStringContainsString('nebula-drawer--dialog', $html);
        self::assertStringNotContainsString('type="radio"', $html);
        self::assertStringNotContainsString('type="hidden"', $html);
    }

    /**
     * @param list<array{value: string, label: string}> $options
     */
    private function render(array $options): string
    {
        $data = ['config' => '{}', 'field_id' => 'cms_block', 'options' => $options];
        $block = $this->createStub(Template::class);
        $block->method('getData')->willReturnCallback(static fn ($key = '') => $data[$key] ?? null);
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);
        $escaper->method('escapeJs')->willReturnArgument(0);
        $escaper->method('escapeHtmlAttr')->willReturnCallback(static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES));

        ob_start();
        (function () use ($block, $escaper): void {
            include self::TEMPLATE;
        })();

        return (string) ob_get_clean();
    }
}
