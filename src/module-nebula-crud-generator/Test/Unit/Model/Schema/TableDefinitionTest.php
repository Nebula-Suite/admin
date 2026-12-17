<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit\Model\Schema;

use PHPUnit\Framework\TestCase;
use Nebula\CrudGenerator\Model\Schema\ColumnDefinition;
use Nebula\CrudGenerator\Model\Schema\TableDefinition;

class TableDefinitionTest extends TestCase
{
    public function testExposesColumnsPrimaryKeyAndForeignKeys(): void
    {
        $id = new ColumnDefinition('post_id', 'int', false, true);
        $store = new ColumnDefinition('store_id', 'smallint', false, false);
        $table = new TableDefinition(
            'qoliber_blog_post',
            ['post_id' => $id, 'store_id' => $store],
            'post_id',
            [['column' => 'store_id', 'referenceTable' => 'store', 'referenceColumn' => 'store_id']]
        );

        self::assertSame('qoliber_blog_post', $table->name);
        self::assertSame('post_id', $table->primaryKey);
        self::assertSame($store, $table->getColumn('store_id'));
        self::assertNull($table->getColumn('missing'));
        self::assertSame('store', $table->foreignKeyFor('store_id')['referenceTable']);
        self::assertNull($table->foreignKeyFor('post_id'));
    }
}
