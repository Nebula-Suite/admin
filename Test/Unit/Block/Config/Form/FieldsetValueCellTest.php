<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Block\Config\Form;

use Nebula\Core\Block\Config\Form\Fieldset;
use PHPUnit\Framework\TestCase;

/**
 * A vendor field renderer's control is lifted out of its `<td class="value">` through DOMDocument,
 * which drops Alpine's `@event` attributes. The Validate VAT Number button shipped without its
 * click handler that way (#812).
 */
final class FieldsetValueCellTest extends TestCase
{
    /**
     * @param string $html vendor renderer output
     * @return string|null the value cell's inner HTML
     */
    private function extract(string $html): ?string
    {
        $fieldset = (new \ReflectionClass(Fieldset::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(Fieldset::class, 'extractValueCellInner');

        return $method->invoke($fieldset, $html);
    }

    public function testEventShorthandSurvivesAsXOn(): void
    {
        $inner = $this->extract(
            '<tr><td class="label">VAT</td><td class="value">'
            . '<button type="button" @click.prevent="validate()" @keydown.enter="go()">Validate</button>'
            . '</td></tr>'
        );

        self::assertStringContainsString('x-on:click.prevent="validate()"', (string) $inner);
        self::assertStringContainsString('x-on:keydown.enter="go()"', (string) $inner);
    }

    public function testAtSignsInsideValuesAndTextAreLeftAlone(): void
    {
        $inner = (string) $this->extract(
            '<tr><td class="value"><input value="a @b" placeholder=\'x @y\'> mail @shop</td></tr>'
        );

        self::assertStringContainsString('value="a @b"', $inner);
        self::assertStringContainsString('placeholder="x @y"', $inner);
        self::assertStringContainsString('mail @shop', $inner);
        self::assertStringNotContainsString('x-on:', $inner);
    }

    public function testControlSurvivesWhenTheRewriteRegexGivesUp(): void
    {
        $attributes = str_repeat(' data-a="1"', 5000);
        $inner = (string) $this->extract(
            '<tr><td class="value"><button type="button"' . $attributes . ' @click="go()">Go</button></td></tr>'
        );

        self::assertStringContainsString('<button', $inner);
        self::assertStringContainsString('Go</button>', $inner);
    }
}
