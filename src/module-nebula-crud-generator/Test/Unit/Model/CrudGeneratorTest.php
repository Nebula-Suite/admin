<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Nebula\CrudGenerator\Model\Schema\ColumnDefinition;
use Nebula\CrudGenerator\Model\Schema\TableDefinition;
use Nebula\CrudGenerator\Model\Mapping\FieldMapper;
use Nebula\CrudGenerator\Model\Mapping\GeneratorOptions;
use Nebula\CrudGenerator\Model\Mapping\PhpTypeMapper;
use Nebula\CrudGenerator\Model\Plan\CrudPlanFactory;
use Nebula\CrudGenerator\Model\Template\TemplateRenderer;
use Nebula\CrudGenerator\Model\Generator\PhpFileGenerator;
use Nebula\CrudGenerator\Model\Generator\GridDefinitionBuilder;
use Nebula\CrudGenerator\Model\Generator\FormDefinitionBuilder;
use Nebula\CrudGenerator\Model\Generator\Xml\ModuleXmlBuilder;
use Nebula\CrudGenerator\Model\Generator\Xml\DiXmlBuilder;
use Nebula\CrudGenerator\Model\Generator\Xml\AclXmlBuilder;
use Nebula\CrudGenerator\Model\Generator\Xml\MenuXmlBuilder;
use Nebula\CrudGenerator\Model\Generator\Xml\RoutesXmlBuilder;
use Nebula\CrudGenerator\Model\Generator\Xml\LayoutXmlBuilder;
use Nebula\CrudGenerator\Model\CrudGenerator;

class CrudGeneratorTest extends TestCase
{
    private function plan(?string $ownerComposerName = null)
    {
        $table = new TableDefinition('vendor_module_post', [
            'post_id' => new ColumnDefinition('post_id', 'int', false, true),
            'title'   => new ColumnDefinition('title', 'varchar', false, false, 255),
        ], 'post_id');
        return (new CrudPlanFactory(new FieldMapper(new PhpTypeMapper())))
            ->create($table, new GeneratorOptions('Vendor_Module', ownerComposerName: $ownerComposerName));
    }

    private function composerFile(array $files): ?\Nebula\CrudGenerator\Model\Generator\GeneratedFile
    {
        return $this->fileByPath($files, 'composer.json');
    }

    private function fileByPath(array $files, string $relativePath): ?\Nebula\CrudGenerator\Model\Generator\GeneratedFile
    {
        foreach ($files as $file) {
            if ($file->relativePath === $relativePath) {
                return $file;
            }
        }
        return null;
    }

    private function generator(): CrudGenerator
    {
        return new CrudGenerator(
            new PhpFileGenerator(new TemplateRenderer()),
            new GridDefinitionBuilder(),
            new FormDefinitionBuilder(),
            new ModuleXmlBuilder(),
            new DiXmlBuilder(),
            new AclXmlBuilder(),
            new MenuXmlBuilder(),
            new RoutesXmlBuilder(),
            new LayoutXmlBuilder(),
        );
    }

    public function testRendersFullTree(): void
    {
        $paths = array_map(static fn ($f) => $f->relativePath, $this->generator()->render($this->plan()));

        foreach (
            [
            'registration.php',
            'composer.json',
            'etc/module.xml',
            'etc/di.xml',
            'etc/acl.xml',
            'etc/adminhtml/menu.xml',
            'etc/adminhtml/routes.xml',
            'Api/Data/PostInterface.php',
            'Model/PostRepository.php',
            'view/adminhtml/grid/vendor_module_post_listing.json',
            'view/adminhtml/form/vendor_module_post_edit.json',
            'view/adminhtml/layout/vendor_module_post_index.xml',
            'view/adminhtml/layout/vendor_module_post_edit.xml',
            ] as $expected
        ) {
            self::assertContains($expected, $paths, "Missing $expected");
        }
    }

    public function testGeneratedSaveControllerWhitelistsFormFieldsAndExcludesPrimaryKey(): void
    {
        $save = $this->fileByPath($this->generator()->render($this->plan()), 'Controller/Adminhtml/Post/Save.php');
        self::assertNotNull($save, 'Save controller was not generated');

        // The editable form field is whitelisted and it is the ONLY entry, so the
        // primary key (post_id) is excluded — it comes from the URL, not the body.
        self::assertStringContainsString(
            "private const ALLOWED_FIELDS = [\n        'title',\n    ];",
            $save->contents
        );

        // The payload is filtered before it reaches the entity: no raw
        // mass-assignment of the whole request.
        self::assertStringContainsString(
            'array_intersect_key($data, array_flip(self::ALLOWED_FIELDS))',
            $save->contents
        );
        self::assertStringNotContainsString('addData($this->getRequest()->getPostValue())', $save->contents);
    }

    public function testComposerJsonRequiresThePublishedNebulaRuntimePackages(): void
    {
        $files = $this->generator()->render($this->plan());
        $composerFile = null;
        foreach ($files as $file) {
            if ($file->relativePath === 'composer.json') {
                $composerFile = $file;
                break;
            }
        }
        self::assertNotNull($composerFile, 'composer.json was not generated');

        $composer = json_decode($composerFile->contents, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('~8.3.0 || ~8.4.0 || ~8.5.0', $composer['require']['php']);

        // A sequence alone cannot install the classes used by a generated module.
        foreach (['component', 'grid', 'form'] as $module) {
            self::assertSame('^1.0', $composer['require']['nebula/module-' . $module]);
            $manifest = json_decode((string) file_get_contents(
                dirname(__DIR__, 4) . '/module-nebula-' . $module . '/composer.json'
            ), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame('nebula/module-' . $module, $manifest['name']);
        }
        self::assertArrayNotHasKey('magento/module-cms', $composer['require']);
    }

    public function testComposerJsonRequiresOwnerPackageWhenResolved(): void
    {
        $files = $this->generator()->render($this->plan('magento/module-cms'));
        $composerFile = $this->composerFile($files);
        self::assertNotNull($composerFile, 'composer.json was not generated');

        $composer = json_decode($composerFile->contents, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('*', $composer['require']['magento/module-cms']);
    }

    public function testComposerJsonSkipsOwnerRequireWhenUnresolved(): void
    {
        $files = $this->generator()->render($this->plan());
        $composerFile = $this->composerFile($files);
        self::assertNotNull($composerFile, 'composer.json was not generated');

        $composer = json_decode($composerFile->contents, true, 512, JSON_THROW_ON_ERROR);

        // Without a resolved owner, retain the required runtime dependencies only.
        self::assertCount(4, $composer['require'], 'Only PHP and the three Nebula runtime packages should be present');
        self::assertArrayHasKey('php', $composer['require']);
    }
}
