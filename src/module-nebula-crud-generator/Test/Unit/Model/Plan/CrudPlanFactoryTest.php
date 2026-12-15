<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit\Model\Plan;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\CrudGenerator\Model\Schema\ColumnDefinition;
use Nebula\CrudGenerator\Model\Schema\TableDefinition;
use Nebula\CrudGenerator\Model\Mapping\FieldMapper;
use Nebula\CrudGenerator\Model\Mapping\GeneratorOptions;
use Nebula\CrudGenerator\Model\Mapping\PhpTypeMapper;
use Nebula\CrudGenerator\Model\Plan\CrudPlanFactory;

class CrudPlanFactoryTest extends TestCase
{
    private function table(): TableDefinition
    {
        return new TableDefinition('vendor_module_post', [
            'post_id'    => new ColumnDefinition('post_id', 'int', false, true),
            'title'      => new ColumnDefinition('title', 'varchar', false, false, 255),
            'created_at' => new ColumnDefinition('created_at', 'timestamp', false, false),
        ], 'post_id');
    }

    private function factory(): CrudPlanFactory
    {
        return new CrudPlanFactory(new FieldMapper(new PhpTypeMapper()));
    }

    public function testDerivesNamesAndClasses(): void
    {
        $plan = $this->factory()->create($this->table(), new GeneratorOptions('Vendor_Module'));

        self::assertSame('Vendor', $plan->vendor);
        self::assertSame('Module', $plan->moduleName);
        self::assertSame('Vendor\\Module', $plan->namespace);
        self::assertSame('Post', $plan->entity);
        self::assertSame('Post', $plan->label);
        self::assertSame('post_id', $plan->primaryKey);
        self::assertSame('vendor_module_post_listing', $plan->gridId);
        self::assertSame('vendor_module_post_edit', $plan->formId);
        self::assertSame('Vendor_Module::post', $plan->aclResource);
        self::assertSame('Magento_Backend::content', $plan->menuParent);
        self::assertSame('Vendor\\Module\\Api\\Data\\PostInterface', $plan->dataInterface());
        self::assertSame('Vendor\\Module\\Api\\PostRepositoryInterface', $plan->repositoryInterface());
        self::assertSame('Vendor\\Module\\Model\\ResourceModel\\Post\\Collection', $plan->collectionClass());
        self::assertSame('Vendor\\Module\\Model\\DataProvider\\PostFormDataProvider', $plan->formDataProviderClass());
        self::assertSame('vendor_module_post.collection', $plan->collectionAlias());
        self::assertSame('vendor_module_post.form', $plan->formProviderAlias());
    }

    public function testDefaultSortPrefersCreatedAt(): void
    {
        $plan = $this->factory()->create($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertSame('created_at', $plan->defaultSortField);
        self::assertSame('desc', $plan->defaultSortDirection);
    }

    public function testEntityOverrideAndPluralMenuTitle(): void
    {
        $plan = $this->factory()->create($this->table(), new GeneratorOptions('Vendor_Module', entity: 'Article'));
        self::assertSame('Article', $plan->entity);
        self::assertSame('Articles', $plan->menuTitle);
    }

    public function testHumanizesPascalCaseEntityIntoLabel(): void
    {
        $table = new TableDefinition('vendor_module_cms_block', [
            'block_id' => new ColumnDefinition('block_id', 'int', false, true),
        ], 'block_id');
        $plan = $this->factory()->create($table, new GeneratorOptions('Vendor_Module'));

        self::assertSame('CmsBlock', $plan->entity);
        self::assertSame('Cms Block', $plan->label);
        self::assertSame('Cms Blocks', $plan->menuTitle);
    }

    public function testExposesIntIdentityPrimaryKeyType(): void
    {
        $plan = $this->factory()->create($this->table(), new GeneratorOptions('Vendor_Module'));
        self::assertSame('int', $plan->primaryKeyPhpType);
        self::assertTrue($plan->primaryKeyIsIdentity);
    }

    public function testExposesStringNonIdentityPrimaryKeyType(): void
    {
        $table = new TableDefinition('vendor_module_country', [
            'code' => new ColumnDefinition('code', 'varchar', false, false, 3),
            'name' => new ColumnDefinition('name', 'varchar', false, false, 255),
        ], 'code');
        $plan = $this->factory()->create($table, new GeneratorOptions('Vendor_Module'));

        self::assertSame('code', $plan->primaryKey);
        self::assertSame('string', $plan->primaryKeyPhpType);
        self::assertFalse($plan->primaryKeyIsIdentity);
    }

    public function testThrowsWithoutPrimaryKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $table = new TableDefinition('vendor_module_post', [
            'title' => new ColumnDefinition('title', 'varchar', false, false, 255),
        ], null);
        $this->factory()->create($table, new GeneratorOptions('Vendor_Module'));
    }

    #[DataProvider('entityDerivationProvider')]
    public function testDerivesEntityViaSingularize(string $tableName, string $expectedEntity): void
    {
        $table = new TableDefinition($tableName, [
            'id' => new ColumnDefinition('id', 'int', false, true),
        ], 'id');
        $plan = $this->factory()->create($table, new GeneratorOptions('Vendor_Module'));

        self::assertSame($expectedEntity, $plan->entity);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function entityDerivationProvider(): array
    {
        return [
            'addresses'  => ['vendor_module_addresses', 'Address'],
            'categories' => ['vendor_module_categories', 'Category'],
            'status'     => ['vendor_module_status', 'Status'],
            'items'      => ['vendor_module_items', 'Item'],
            'post'       => ['vendor_module_post', 'Post'],
        ];
    }

    public function testPluralizeYToIes(): void
    {
        $plan = $this->factory()->create($this->table(), new GeneratorOptions('Vendor_Module', entity: 'Category'));
        self::assertSame('Categories', $plan->menuTitle);
    }

    public function testDefaultSortFallsBackToPrimaryKey(): void
    {
        $table = new TableDefinition('vendor_module_post', [
            'post_id' => new ColumnDefinition('post_id', 'int', false, true),
            'title'   => new ColumnDefinition('title', 'varchar', false, false, 255),
        ], 'post_id');
        $plan = $this->factory()->create($table, new GeneratorOptions('Vendor_Module'));

        self::assertSame('post_id', $plan->defaultSortField);
        self::assertSame('asc', $plan->defaultSortDirection);
    }

    public function testThrowsForInvalidModuleShape(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->factory()->create($this->table(), new GeneratorOptions('notvalidmodule'));
    }

    public function testClassNameHelpers(): void
    {
        $plan = $this->factory()->create($this->table(), new GeneratorOptions('Vendor_Module'));

        self::assertSame('Vendor\\Module\\Model\\Post', $plan->modelClass());
        self::assertSame('Vendor\\Module\\Model\\ResourceModel\\Post', $plan->resourceClass());
        self::assertSame('Vendor\\Module\\Model\\PostRepository', $plan->repositoryClass());
        self::assertSame('Vendor\\Module\\Api\\Data\\PostSearchResultsInterface', $plan->searchResultsInterface());
        self::assertSame('Vendor\\Module\\Controller\\Adminhtml\\Post', $plan->controllerNamespace());
    }

    public function testRouteAndSortOrderDefaults(): void
    {
        $plan = $this->factory()->create($this->table(), new GeneratorOptions('Vendor_Module'));

        self::assertSame('vendor_module', $plan->route);
        self::assertSame(10, $plan->sortOrder);
    }

    public function testThrowsForEntityWithSlash(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Entity/');
        $this->factory()->create(
            $this->table(),
            new GeneratorOptions('Vendor_Module', entity: '../../../../tmp/pwn')
        );
    }

    public function testThrowsForEntityWithDotDot(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->factory()->create($this->table(), new GeneratorOptions('Vendor_Module', entity: '..'));
    }

    public function testThrowsForRouteWithSlash(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Route/');
        $this->factory()->create(
            $this->table(),
            new GeneratorOptions('Vendor_Module', route: '../../../../tmp/pwn')
        );
    }

    public function testThrowsForRouteWithUppercase(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->factory()->create($this->table(), new GeneratorOptions('Vendor_Module', route: 'Vendor_Module'));
    }

    public function testThrowsForMalformedAclResource(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/ACL resource/');
        $this->factory()->create($this->table(), new GeneratorOptions('Vendor_Module', acl: 'not-an-acl-id'));
    }

    public function testThrowsForMalformedMenuParent(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Menu parent/');
        $this->factory()->create(
            $this->table(),
            new GeneratorOptions('Vendor_Module', menuParent: 'not-an-acl-id')
        );
    }

    public function testAcceptsWellShapedAclAndMenuParent(): void
    {
        $plan = $this->factory()->create(
            $this->table(),
            new GeneratorOptions('Vendor_Module', menuParent: 'Vendor_Other::parent', acl: 'Vendor_Module::custom')
        );
        self::assertSame('Vendor_Module::custom', $plan->aclResource);
        self::assertSame('Vendor_Other::parent', $plan->menuParent);
    }
}
