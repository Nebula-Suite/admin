<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit\Model\Mapping;

use PHPUnit\Framework\TestCase;
use Nebula\CrudGenerator\Model\Schema\ColumnDefinition;
use Nebula\CrudGenerator\Model\Mapping\MappedColumn;
use Nebula\CrudGenerator\Model\Mapping\GeneratorOptions;

class MappedColumnTest extends TestCase
{
    public function testFlagsAndNameHelpers(): void
    {
        $col = new ColumnDefinition('is_active', 'boolean', false, false);
        $mapped = new MappedColumn($col, 'bool', false, 'toggle', false, null, 'text', 'select', true, false);

        self::assertTrue($mapped->inForm());
        self::assertTrue($mapped->inGrid());
        self::assertSame('IsActive', $mapped->studly());
        self::assertSame('isActive', $mapped->camel());
    }

    public function testNotInFormOrGridWhenNull(): void
    {
        $col = new ColumnDefinition('content', 'text', true, false);
        $mapped = new MappedColumn($col, 'string', true, 'textarea', false, null, null, null, false, false);
        self::assertTrue($mapped->inForm());
        self::assertFalse($mapped->inGrid());
    }

    public function testParseList(): void
    {
        self::assertSame(['a', 'b', 'c'], GeneratorOptions::parseList('a, b ,c'));
        self::assertSame([], GeneratorOptions::parseList(null));
        self::assertSame([], GeneratorOptions::parseList(''));
    }
}
