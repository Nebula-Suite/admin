<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\View;

use Magento\Framework\Escaper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Renders the form shell and reads back the hidden inputs built from `routeFields`, which hold a
 * list when the definition uses `array:field`.
 */
class FormShellRouteFieldsTest extends TestCase
{
    /**
     * @return array<string, array{string|string[], list<array{string, string}>}>
     */
    public static function routeFieldValues(): array
    {
        $markup = '"><script>';

        return [
            'single value' => ['7', [['ids', '7']]],
            'list' => [['3', '5'], [['ids[]', '3'], ['ids[]', '5']]],
            'empty list' => [[], []],
            'markup in a list' => [[$markup], [['ids[]', $markup]]],
        ];
    }

    /**
     * @param string|string[]             $value
     * @param list<array{string, string}> $expected
     */
    #[DataProvider('routeFieldValues')]
    public function testEachRouteFieldValueIsPostedAsItsOwnInput(string|array $value, array $expected): void
    {
        $html = $this->render(['ids' => $value]);

        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR);
        $inputs = [];
        foreach ($document->getElementsByTagName('input') as $input) {
            if (str_starts_with($input->getAttribute('name'), 'ids')) {
                $inputs[] = [$input->getAttribute('name'), $input->getAttribute('value')];
            }
        }

        self::assertSame($expected, $inputs);
        self::assertStringNotContainsString('<script>', $html);
    }

    /**
     * @param array<string, string|string[]> $routeFields
     */
    private function render(array $routeFields): string
    {
        $escape = static fn (mixed $text): string => htmlspecialchars((string) $text, ENT_QUOTES);
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnCallback($escape);
        $escaper->method('escapeHtmlAttr')->willReturnCallback($escape);
        $escaper->method('escapeUrl')->willReturnCallback($escape);
        $escaper->method('escapeJs')->willReturnCallback($escape);

        $block = new class {
            public function getFormId(): string
            {
                return 'test_form';
            }

            public function getChildHtml(): string
            {
                return '';
            }
        };
        $title = 'Title';
        $formKey = 'key';
        $saveUrl = $backUrl = $deleteUrl = 'https://example.test/';
        $isNew = true;

        ob_start();
        include dirname(__DIR__, 3) . '/view/adminhtml/templates/form-shell.phtml';

        return (string) ob_get_clean();
    }
}
