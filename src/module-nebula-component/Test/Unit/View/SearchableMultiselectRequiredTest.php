<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\View;

use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Template;
use PHPUnit\Framework\TestCase;

/**
 * The searchable multiselect hands its component whether a selection is required, which its model validates.
 */
class SearchableMultiselectRequiredTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/snippet/searchable_multiselect.phtml';

    public function testTheComponentIsToldWhetherASelectionIsRequired(): void
    {
        self::assertTrue($this->componentConfig(true)['required']);
        self::assertFalse($this->componentConfig(false)['required']);
        self::assertFalse($this->componentConfig(null)['required'], 'a caller that says nothing, like the category tree');
    }

    /**
     * @return array<string, mixed>
     */
    private function componentConfig(?bool $required): array
    {
        $data = ['field_name' => 'product[style_general][]', 'options' => [['value' => '4', 'label' => 'Base Layer']], 'selected' => [], 'label' => 'Style'];
        if ($required !== null) {
            $data['required'] = $required;
        }
        $block = $this->createStub(Template::class);
        $block->method('getData')->willReturnCallback(static fn ($key = '') => $data[$key] ?? null);

        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);
        $escaper->method('escapeJs')->willReturnArgument(0);
        $escaper->method('escapeHtmlAttr')->willReturnCallback(static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES));

        $html = (static function (Template $block, Escaper $escaper): string {
            ob_start();
            include self::TEMPLATE;

            return (string) ob_get_clean();
        })($block, $escaper);

        self::assertSame(1, preg_match('/nebulaMultiselect\((.*?)\)"/s', $html, $match));

        return json_decode(html_entity_decode($match[1], ENT_QUOTES), true, 512, JSON_THROW_ON_ERROR);
    }
}
