<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit\Model\Schema;

use PHPUnit\Framework\TestCase;
use Nebula\CrudGenerator\Model\Schema\ColumnDefinition;

class ColumnDefinitionTest extends TestCase
{
    public function testHoldsColumnMetadata(): void
    {
        $col = new ColumnDefinition('title', 'varchar', true, false, 255, null, 'The title');
        self::assertSame('title', $col->name);
        self::assertSame('varchar', $col->xsiType);
        self::assertTrue($col->nullable);
        self::assertFalse($col->identity);
        self::assertSame(255, $col->length);
        self::assertNull($col->default);
        self::assertSame('The title', $col->comment);
        self::assertFalse($col->isBoolean());
    }

    public function testTinyintLengthOneIsBoolean(): void
    {
        $col = new ColumnDefinition('is_active', 'tinyint', false, false, 1, '0', null);
        self::assertTrue($col->isBoolean());
    }

    public function testTinyintLengthFourIsNotBoolean(): void
    {
        $col = new ColumnDefinition('status', 'tinyint', false, false, 4, null, null);
        self::assertFalse($col->isBoolean());
    }

    public function testBooleanTypeIsBoolean(): void
    {
        $col = new ColumnDefinition('enabled', 'boolean', false, false, null, null, null);
        self::assertTrue($col->isBoolean());
    }

    public function testOnUpdateDefaultsToFalse(): void
    {
        $col = new ColumnDefinition('update_time', 'timestamp', false, false);
        self::assertFalse($col->onUpdate);
    }

    public function testOnUpdateCanBeSetTrue(): void
    {
        $col = new ColumnDefinition('touched_at', 'timestamp', false, false, null, 'CURRENT_TIMESTAMP', null, true);
        self::assertTrue($col->onUpdate);
    }
}
