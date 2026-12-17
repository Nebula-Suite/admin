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
use Nebula\CrudGenerator\Model\Generator\GridDefinitionBuilder;

class GridDefinitionBuilderTest extends TestCase
{
    private function plan()
    {
        $table = new TableDefinition('vendor_module_post', [
            'post_id'    => new ColumnDefinition('post_id', 'int', false, true),
            'title'      => new ColumnDefinition('title', 'varchar', false, false, 255),
            'content'    => new ColumnDefinition('content', 'text', true, false),
            'created_at' => new ColumnDefinition('created_at', 'timestamp', false, false),
        ], 'post_id');
        return (new CrudPlanFactory(new FieldMapper(new PhpTypeMapper())))
            ->create($table, new GeneratorOptions('Vendor_Module'));
    }

    public function testGridArrayShape(): void
    {
        $array = (new GridDefinitionBuilder())->toArray($this->plan());

        self::assertSame('vendor_module_post_listing', $array['id']);
        self::assertSame('grid.collection', $array['dataSource']['provider']);
        self::assertSame('vendor_module_post.collection', $array['dataSource']['config']['collection']);
        self::assertSame('created_at', $array['settings']['defaultSort']['field']);
        self::assertArrayHasKey('post_id', $array['columns']);
        self::assertArrayHasKey('title', $array['columns']);
        // Long text stays out of the grid.
        self::assertArrayNotHasKey('content', $array['columns']);
        self::assertTrue($array['columns']['title']['searchable']);
    }

    public function testSettingsIncludeAddButton(): void
    {
        $array = (new GridDefinitionBuilder())->toArray($this->plan());

        self::assertSame('Add New Post', $array['settings']['addButton']['label']);
        self::assertSame('vendor_module/post/new', $array['settings']['addButton']['url']);
    }

    public function testActionsColumnHasEditActionWithPkPlaceholder(): void
    {
        $array = (new GridDefinitionBuilder())->toArray($this->plan());

        self::assertArrayHasKey('actions', $array['columns']);
        self::assertSame('actions', $array['columns']['actions']['type']);
        self::assertSame(999, $array['columns']['actions']['position']);

        $actions = $array['columns']['actions']['actions'];
        $edit = current(array_filter($actions, static fn (array $a): bool => $a['label'] === 'Edit'));
        self::assertNotFalse($edit);
        self::assertStringContainsString('{{post_id}}', $edit['url']);
        self::assertSame('vendor_module/post/edit/post_id/{{post_id}}', $edit['url']);
    }

    public function testActionsColumnHasPostDeleteRowAction(): void
    {
        $array = (new GridDefinitionBuilder())->toArray($this->plan());

        $actions = $array['columns']['actions']['actions'];
        $delete = current(array_filter($actions, static fn (array $a): bool => $a['label'] === 'Delete'));
        self::assertNotFalse($delete);
        self::assertStringContainsString('{{post_id}}', $delete['url']);
        self::assertSame('post', $delete['method']);
        self::assertArrayHasKey('confirm', $delete);
    }

    public function testSettingsIncludeDeleteMassAction(): void
    {
        $array = (new GridDefinitionBuilder())->toArray($this->plan());

        self::assertArrayHasKey('massActions', $array['settings']);
        $massActions = $array['settings']['massActions'];
        self::assertIsArray($massActions);
        $delete = current(array_filter($massActions, static fn (array $a): bool => $a['label'] === 'Delete'));
        self::assertNotFalse($delete);
        self::assertSame('vendor_module/post/massDelete', $delete['url']);
        self::assertArrayHasKey('confirm', $delete);
        // field/selected are intentionally left unset: the framework defaults
        // the POST field name to "ids".
        self::assertArrayNotHasKey('field', $delete);
        self::assertArrayNotHasKey('selected', $delete);
    }

    public function testBuildProducesJsonFileAtGridPath(): void
    {
        $file = (new GridDefinitionBuilder())->build($this->plan());
        self::assertSame('view/adminhtml/grid/vendor_module_post_listing.json', $file->relativePath);
        self::assertTrue($file->isJson());
        self::assertIsArray(json_decode($file->contents, true));
    }
}
