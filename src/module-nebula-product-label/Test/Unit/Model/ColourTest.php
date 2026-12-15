<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Test\Unit\Model;

use Nebula\ProductLabel\Model\Colour;
use PHPUnit\Framework\TestCase;

class ColourTest extends TestCase
{
    public function testAHexColourIsKeptInLowerCase(): void
    {
        self::assertSame('#a1b2c3', Colour::normalise(' #A1B2C3 '));
    }

    public function testAShortHexColourIsExpanded(): void
    {
        self::assertSame('#ffcc00', Colour::normalise('#fc0'));
    }

    public function testAnythingElseIsRefused(): void
    {
        foreach (['red', '#12345', '#1234567', 'ff0000', '#ff0000;}body{display:none', 'rgb(0,0,0)', '', '#ggg'] as $value) {
            self::assertNull(Colour::normalise($value), $value);
        }
    }
}
