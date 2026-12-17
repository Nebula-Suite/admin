<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit\Model\Schema;

use PHPUnit\Framework\TestCase;
use Nebula\CrudGenerator\Model\Schema\DbSchemaReader;

class DbSchemaReaderTest extends TestCase
{
    private function fixture(string $name): string
    {
        return __DIR__ . '/../../_files/db_schema/' . $name;
    }

    public function testParsesColumnsPrimaryKeyAndForeignKeys(): void
    {
        $table = (new DbSchemaReader())->readFromFile($this->fixture('blog_post.xml'), 'qoliber_blog_post');

        self::assertSame('qoliber_blog_post', $table->name);
        self::assertSame('post_id', $table->primaryKey);
        self::assertCount(6, $table->columns);

        $id = $table->getColumn('post_id');
        self::assertSame('int', $id->xsiType);
        self::assertTrue($id->identity);
        self::assertFalse($id->nullable);

        $title = $table->getColumn('title');
        self::assertSame('varchar', $title->xsiType);
        self::assertSame(255, $title->length);

        $content = $table->getColumn('content');
        self::assertTrue($content->nullable);

        self::assertSame('store', $table->foreignKeyFor('store_id')['referenceTable']);

        self::assertSame('Post ID', $id->comment);
        self::assertSame('1', $table->getColumn('is_active')->default);
        self::assertSame('CURRENT_TIMESTAMP', $table->getColumn('created_at')->default);
    }

    public function testThrowsWhenTableMissing(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/not found/');
        (new DbSchemaReader())->readFromFile($this->fixture('blog_post.xml'), 'no_such_table');
    }

    public function testThrowsOnCompositePrimaryKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/composite primary key/i');
        (new DbSchemaReader())->readFromFile($this->fixture('composite_pk.xml'), 'qoliber_link');
    }

    public function testThrowsWhenFileUnreadable(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new DbSchemaReader())->readFromFile($this->fixture('does_not_exist.xml'), 'qoliber_blog_post');
    }

    /**
     * Magento's declarative-schema soft-delete: a column re-declared with
     * disabled="true" no longer exists in the DB after setup:upgrade. The
     * reader must exclude it from the parsed columns entirely, not just hide
     * it from the form/grid.
     */
    public function testDisabledColumnIsExcludedFromParsedColumns(): void
    {
        $table = (new DbSchemaReader())->readFromFile($this->fixture('disabled_column.xml'), 'qoliber_widget');

        self::assertCount(2, $table->columns);
        self::assertNull($table->getColumn('legacy_name'));
        self::assertNotNull($table->getColumn('name'));
        self::assertNotNull($table->getColumn('widget_id'));
    }

    public function testOnUpdateAttributeIsCapturedOnColumnDefinition(): void
    {
        $table = (new DbSchemaReader())->readFromFile($this->fixture('blog_post.xml'), 'qoliber_blog_post');

        // created_at in the fixture is on_update="false".
        self::assertFalse($table->getColumn('created_at')->onUpdate);
        // title has no on_update attribute at all -> defaults to false.
        self::assertFalse($table->getColumn('title')->onUpdate);
    }
}
