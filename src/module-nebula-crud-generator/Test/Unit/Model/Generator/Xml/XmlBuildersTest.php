<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit\Model\Generator\Xml;

use PHPUnit\Framework\TestCase;
use Nebula\CrudGenerator\Model\Schema\ColumnDefinition;
use Nebula\CrudGenerator\Model\Schema\TableDefinition;
use Nebula\CrudGenerator\Model\Mapping\FieldMapper;
use Nebula\CrudGenerator\Model\Mapping\GeneratorOptions;
use Nebula\CrudGenerator\Model\Mapping\PhpTypeMapper;
use Nebula\CrudGenerator\Model\Plan\CrudPlanFactory;
use Nebula\CrudGenerator\Model\Generator\Xml\ModuleXmlBuilder;
use Nebula\CrudGenerator\Model\Generator\Xml\DiXmlBuilder;
use Nebula\CrudGenerator\Model\Generator\Xml\AclXmlBuilder;
use Nebula\CrudGenerator\Model\Generator\Xml\MenuXmlBuilder;
use Nebula\CrudGenerator\Model\Generator\Xml\RoutesXmlBuilder;
use Nebula\CrudGenerator\Model\Generator\Xml\LayoutXmlBuilder;

class XmlBuildersTest extends TestCase
{
    private function plan(?string $ownerModule = null)
    {
        $table = new TableDefinition('vendor_module_post', [
            'post_id' => new ColumnDefinition('post_id', 'int', false, true),
            'title'   => new ColumnDefinition('title', 'varchar', false, false, 255),
        ], 'post_id');
        return (new CrudPlanFactory(new FieldMapper(new PhpTypeMapper())))
            ->create($table, new GeneratorOptions('Vendor_Module', ownerModule: $ownerModule));
    }

    private function assertWellFormed(string $xml): void
    {
        $dom = new \DOMDocument();
        self::assertTrue($dom->loadXML($xml), 'XML is not well formed: ' . $xml);
    }

    /**
     * Returns the name=>value map of <item> elements nested under the
     * <type name="$typeName"> element, so assertions can be scoped to a
     * single binding block instead of the whole document string.
     *
     * @return array<string, string>
     */
    private function itemsForType(\DOMDocument $dom, string $typeName): array
    {
        $xpath = new \DOMXPath($dom);
        $nodes = $xpath->query(sprintf('//type[@name="%s"]//item', $typeName));

        $items = [];
        foreach ($nodes as $node) {
            /** @var \DOMElement $node */
            $items[$node->getAttribute('name')] = $node->textContent;
        }

        return $items;
    }

    public function testDiHasThreePreferences(): void
    {
        $file = (new DiXmlBuilder())->build($this->plan());
        self::assertSame('etc/di.xml', $file->relativePath);
        $this->assertWellFormed($file->contents);
        self::assertStringContainsString('for="Vendor\\Module\\Api\\Data\\PostInterface"', $file->contents);
        self::assertStringContainsString('type="Vendor\\Module\\Model\\Post"', $file->contents);
        self::assertStringContainsString('for="Vendor\\Module\\Api\\PostRepositoryInterface"', $file->contents);
    }

    public function testDiRegistersCollectionAndFormProviderAliases(): void
    {
        $file = (new DiXmlBuilder())->build($this->plan());
        $this->assertWellFormed($file->contents);

        $dom = new \DOMDocument();
        $dom->loadXML($file->contents);

        $collectionTypeName = 'Nebula\\Grid\\Model\\Registry\\CollectionRegistry';
        $formTypeName = 'Nebula\\Component\\Model\\Registry\\DataProviderRegistry';

        $collectionItems = $this->itemsForType($dom, $collectionTypeName);
        $formItems = $this->itemsForType($dom, $formTypeName);

        // The collection alias/FQCN must live under CollectionRegistry, and
        // nowhere else — this fails if the two bindings are ever cross-wired.
        self::assertArrayHasKey(
            'vendor_module_post.collection',
            $collectionItems,
            'CollectionRegistry type is missing the collection alias binding'
        );
        self::assertSame(
            'Vendor\\Module\\Model\\ResourceModel\\Post\\Collection',
            $collectionItems['vendor_module_post.collection']
        );
        self::assertArrayNotHasKey('vendor_module_post.form', $collectionItems);

        // The form provider alias/FQCN must live under DataProviderRegistry,
        // and nowhere else.
        self::assertArrayHasKey(
            'vendor_module_post.form',
            $formItems,
            'DataProviderRegistry type is missing the form provider alias binding'
        );
        self::assertSame(
            'Vendor\\Module\\Model\\DataProvider\\PostFormDataProvider',
            $formItems['vendor_module_post.form']
        );
        self::assertArrayNotHasKey('vendor_module_post.collection', $formItems);
    }

    public function testAclDeclaresResource(): void
    {
        $file = (new AclXmlBuilder())->build($this->plan());
        $this->assertWellFormed($file->contents);
        self::assertStringContainsString('id="Vendor_Module::post"', $file->contents);
    }

    public function testMenuPointsAtIndexAction(): void
    {
        $file = (new MenuXmlBuilder())->build($this->plan());
        $this->assertWellFormed($file->contents);
        self::assertStringContainsString('action="vendor_module/post/index"', $file->contents);
        self::assertStringContainsString('resource="Vendor_Module::post"', $file->contents);
    }

    public function testRoutesDeclaresFrontName(): void
    {
        $file = (new RoutesXmlBuilder())->build($this->plan());
        $this->assertWellFormed($file->contents);
        self::assertStringContainsString('frontName="vendor_module"', $file->contents);
    }

    public function testLayoutHandlesInsertNebulaBlocks(): void
    {
        $builder = new LayoutXmlBuilder();
        $index = $builder->buildIndex($this->plan());
        $edit = $builder->buildEdit($this->plan());
        self::assertSame('view/adminhtml/layout/vendor_module_post_index.xml', $index->relativePath);
        self::assertSame('view/adminhtml/layout/vendor_module_post_edit.xml', $edit->relativePath);
        $this->assertWellFormed($index->contents);
        $this->assertWellFormed($edit->contents);
        self::assertStringContainsString('Nebula\\Grid\\Block\\Grid', $index->contents);
        self::assertStringContainsString('vendor_module_post_listing', $index->contents);
        self::assertStringContainsString('Nebula\\Form\\Block\\Form', $edit->contents);
        self::assertStringContainsString('vendor_module_post_edit', $edit->contents);
    }

    public function testModuleXmlNamesModule(): void
    {
        $file = (new ModuleXmlBuilder())->build($this->plan());
        $this->assertWellFormed($file->contents);
        self::assertStringContainsString('name="Vendor_Module"', $file->contents);
    }

    public function testModuleXmlDeclaresNebulaDependencySequence(): void
    {
        $file = (new ModuleXmlBuilder())->build($this->plan());
        $this->assertWellFormed($file->contents);

        $dom = new \DOMDocument();
        $dom->loadXML($file->contents);
        $xpath = new \DOMXPath($dom);
        $names = [];
        foreach ($xpath->query('/config/module/sequence/module') as $node) {
            /** @var \DOMElement $node */
            $names[] = $node->getAttribute('name');
        }

        self::assertSame(
            ['Nebula_Component', 'Nebula_Grid', 'Nebula_Form', 'Nebula_Theme'],
            $names
        );
    }

    /**
     * @return string[]
     */
    private function moduleXmlSequenceNames(string $xml): array
    {
        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        $xpath = new \DOMXPath($dom);
        $names = [];
        foreach ($xpath->query('/config/module/sequence/module') as $node) {
            /** @var \DOMElement $node */
            $names[] = $node->getAttribute('name');
        }
        return $names;
    }

    public function testModuleXmlSequenceIncludesOwnerModuleWhenSet(): void
    {
        $file = (new ModuleXmlBuilder())->build($this->plan('Magento_Cms'));
        $this->assertWellFormed($file->contents);

        self::assertSame(
            ['Nebula_Component', 'Nebula_Grid', 'Nebula_Form', 'Nebula_Theme', 'Magento_Cms'],
            $this->moduleXmlSequenceNames($file->contents)
        );
    }

    public function testModuleXmlSequenceOmitsOwnerModuleWhenNotSet(): void
    {
        $file = (new ModuleXmlBuilder())->build($this->plan());
        $this->assertWellFormed($file->contents);

        self::assertNotContains('Magento_Cms', $this->moduleXmlSequenceNames($file->contents));
        self::assertCount(4, $this->moduleXmlSequenceNames($file->contents));
    }

    public function testModuleXmlSequenceOmitsOwnerModuleWhenItIsTheTargetModule(): void
    {
        $file = (new ModuleXmlBuilder())->build($this->plan('Vendor_Module'));
        $this->assertWellFormed($file->contents);

        self::assertSame(
            ['Nebula_Component', 'Nebula_Grid', 'Nebula_Form', 'Nebula_Theme'],
            $this->moduleXmlSequenceNames($file->contents)
        );
    }

    public function testModuleXmlSequenceDoesNotDuplicateOwnerModuleWhenItIsANebulaModule(): void
    {
        $file = (new ModuleXmlBuilder())->build($this->plan('Nebula_Grid'));
        $this->assertWellFormed($file->contents);

        self::assertSame(
            ['Nebula_Component', 'Nebula_Grid', 'Nebula_Form', 'Nebula_Theme'],
            $this->moduleXmlSequenceNames($file->contents)
        );
    }
}
