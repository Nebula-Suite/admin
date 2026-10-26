<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Test\Unit\Model;

use Nebula\ProductLabel\Model\Tone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ToneTest extends TestCase
{
    public function testAPaletteNameIsKept(): void
    {
        self::assertSame('warning', Tone::resolve('warning'));
    }

    public function testAnythingElseResolvesToTheDefault(): void
    {
        foreach (['', '#ff0000', 'Warning', 'dark;}body{', 'l1'] as $value) {
            self::assertSame(Tone::DEFAULT, Tone::resolve($value), $value);
        }
    }

    #[DataProvider('legacyColours')]
    public function testAStoredHexMapsToTheNearestFill(string $hex, string $tone): void
    {
        self::assertSame($tone, Tone::nearest($hex));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function legacyColours(): array
    {
        return [
            'old default' => ['#111827', 'dark'],
            'black' => ['#000', 'dark'],
            'white' => ['#ffffff', 'light'],
            'pale grey' => ['#f3f4f6', 'light'],
            'sale red' => ['#b42318', 'error'],
            'bright red' => ['#ff0000', 'error'],
            'teal' => ['#0e6b68', 'success'],
            'forest green' => ['#1c6b45', 'success'],
            'orange' => ['#f97316', 'warning'],
            'yellow' => ['#facc15', 'warning'],
            'navy' => ['#1e3a8a', 'info'],
            'slate' => ['#64748b', 'secondary'],
        ];
    }

    public function testAValueThatIsNotHexMapsToTheDefault(): void
    {
        self::assertSame(Tone::DEFAULT, Tone::nearest('red'));
    }

    public function testPrimaryIsNeverAMatch(): void
    {
        self::assertNotContains('primary', array_map(Tone::nearest(...), ['#111827', '#e5e7eb', '#4f46e5']));
    }
}
