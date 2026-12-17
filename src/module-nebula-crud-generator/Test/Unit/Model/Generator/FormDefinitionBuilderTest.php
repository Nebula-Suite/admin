<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit\Model\Generator;

use PHPUnit\Framework\TestCase;
use Nebula\CrudGenerator\Model\Schema\ColumnDefinition;
use Nebula\CrudGenerator\Model\Schema\TableDefinition;
use Nebula\CrudGenerator\Model\Mapping\FieldMapper;
use Nebula\CrudGenerator\Model\Mapping\GeneratorOptions;
use Nebula\CrudGenerator\Model\Mapping\PhpTypeMapper;
use Nebula\CrudGenerator\Model\Plan\CrudPlanFactory;
use Nebula\CrudGenerator\Model\Generator\FormDefinitionBuilder;

class FormDefinitionBuilderTest extends TestCase
{
    private function plan()
    {
        $table = new TableDefinition('vendor_module_post', [
            'post_id'    => new ColumnDefinition('post_id', 'int', false, true),
            'title'      => new ColumnDefinition('title', 'varchar', false, false, 255),
            'author_id'  => new ColumnDefinition('author_id', 'int', true, false),
            'created_at' => new ColumnDefinition('created_at', 'timestamp', false, false),
        ], 'post_id', [
            ['column' => 'author_id', 'referenceTable' => 'vendor_module_author', 'referenceColumn' => 'author_id'],
        ]);
        return (new CrudPlanFactory(new FieldMapper(new PhpTypeMapper())))
            ->create($table, new GeneratorOptions('Vendor_Module'));
    }

    public function testFormArrayShape(): void
    {
        $array = (new FormDefinitionBuilder())->toArray($this->plan());

        self::assertSame('vendor_module_post_edit', $array['id']);
        self::assertSame('vendor_module_post.form', $array['dataSource']['provider']);
        self::assertSame('post_id', $array['settings']['identifierField']);
        self::assertSame('vendor_module/post/save', $array['settings']['saveUrl']);

        $fields = $array['fieldsets']['general']['fields'];
        self::assertSame('hidden', $fields['post_id']['type']);
        self::assertSame('text', $fields['title']['type']);
        self::assertTrue($fields['title']['required']);
        self::assertSame('select', $fields['author_id']['type']);
        // created_at is excluded from the form.
        self::assertArrayNotHasKey('created_at', $fields);
    }

    public function testForeignKeysNeedingSource(): void
    {
        self::assertSame(['author_id'], (new FormDefinitionBuilder())->foreignKeysNeedingSource($this->plan()));
    }
}
