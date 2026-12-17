<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\CrudGenerator\Model\Schema\DbSchemaReader;
use Nebula\CrudGenerator\Model\Mapping\FieldMapper;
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

class GoldenMasterTest extends TestCase
{
    #[DataProvider('cases')]
    public function testGeneratedTreeMatchesGolden(string $case, string $table): void
    {
        $dir = __DIR__ . '/_files/golden/' . $case;
        $options = require $dir . '/options.php';
        $tableDef = (new DbSchemaReader())->readFromFile($dir . '/db_schema.xml', $table);
        $plan = (new CrudPlanFactory(new FieldMapper(new PhpTypeMapper())))->create($tableDef, $options);
        $files = $this->generator()->render($plan);

        $regenerate = getenv('CRUDGEN_REGENERATE') === '1';
        foreach ($files as $file) {
            $expectedPath = $dir . '/expected/' . $file->relativePath;
            if ($regenerate) {
                @mkdir(dirname($expectedPath), 0777, true);
                file_put_contents($expectedPath, $file->contents);
                continue;
            }
            self::assertFileExists($expectedPath, 'No golden file for ' . $file->relativePath);
            self::assertSame(
                file_get_contents($expectedPath),
                $file->contents,
                'Drift in ' . $file->relativePath
            );
        }
        if ($regenerate) {
            self::markTestSkipped('Regenerated golden files for ' . $case);
        }
    }

    public static function cases(): array
    {
        return [
            'minimal'      => ['minimal', 'vendor_module_note'],
            'foreign_keys' => ['foreign_keys', 'vendor_module_comment'],
            'all_types'    => ['all_types', 'vendor_module_thing'],
            'store_scoped' => ['store_scoped', 'vendor_module_banner'],
            'stress'       => ['stress', 'vendor_module_widget'],
            'string_pk'    => ['string_pk', 'vendor_module_country'],
        ];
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
}
