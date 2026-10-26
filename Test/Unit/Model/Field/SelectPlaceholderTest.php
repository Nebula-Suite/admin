<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\Model\Field;

use Nebula\Form\Model\Field\SelectPlaceholder;
use PHPUnit\Framework\TestCase;

/**
 * A select gets "-- Please Select --" unless its source already offers an empty value.
 */
class SelectPlaceholderTest extends TestCase
{
    public function testAnEmptyValueRowMakesThePlaceholderRedundant(): void
    {
        self::assertFalse(SelectPlaceholder::needed([['value' => '', 'label' => 'Use shop setting'], ['value' => 'a', 'label' => 'A']]));
        self::assertFalse(SelectPlaceholder::needed([['value' => null, 'label' => 'None']]));
        self::assertFalse(SelectPlaceholder::needed(['', 'a']));
    }

    public function testZeroIsAChoiceNotEmpty(): void
    {
        self::assertTrue(SelectPlaceholder::needed([['value' => '0', 'label' => 'No'], ['value' => 1, 'label' => 'Yes']]));
    }

    public function testGroupHeadersAndNestedRowsDoNotCount(): void
    {
        self::assertTrue(SelectPlaceholder::needed([
            ['value' => '', 'label' => 'Main Website', 'group' => true],
            ['value' => [['value' => '', 'label' => 'x']], 'label' => 'Nested'],
            ['value' => '1', 'label' => 'Default Store View', 'depth' => 2],
        ]));
    }

    public function testAnEmptySourceGetsThePlaceholder(): void
    {
        self::assertTrue(SelectPlaceholder::needed([]));
    }
}
