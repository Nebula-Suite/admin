<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit\Console\Command;

use PHPUnit\Framework\TestCase;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Nebula\CrudGenerator\Console\Command\GenerateCrudCommand;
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
use Nebula\CrudGenerator\Model\Validation\PhpLintValidator;
use Nebula\CrudGenerator\Model\Validation\JsonSchemaValidator;
use Nebula\CrudGenerator\Model\Validation\XmlXsdValidator;
use Nebula\CrudGenerator\Model\Validation\ValidationPipeline;
use Nebula\CrudGenerator\Model\Output\FileWriter;
use Symfony\Component\Console\Tester\CommandTester;

class GenerateCrudCommandTest extends TestCase
{
    private string $tempRoot;

    protected function setUp(): void
    {
        $this->tempRoot = sys_get_temp_dir() . '/nebula_crudgen_cmd_' . uniqid('', true);
        mkdir($this->tempRoot, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempRoot)) {
            exec('rm -rf ' . escapeshellarg($this->tempRoot));
        }
    }

    private function buildCommand(DirectoryList $directoryList): GenerateCrudCommand
    {
        $gridSchema = realpath(__DIR__ . '/../../../../../module-nebula-component/schemas/grid.schema.json');
        $formSchema = realpath(__DIR__ . '/../../../../../module-nebula-component/schemas/form.schema.json');
        return new GenerateCrudCommand(
            new DbSchemaReader(),
            new CrudPlanFactory(new FieldMapper(new PhpTypeMapper())),
            new CrudGenerator(
                new PhpFileGenerator(new TemplateRenderer()),
                new GridDefinitionBuilder(),
                new FormDefinitionBuilder(),
                new ModuleXmlBuilder(),
                new DiXmlBuilder(),
                new AclXmlBuilder(),
                new MenuXmlBuilder(),
                new RoutesXmlBuilder(),
                new LayoutXmlBuilder(),
            ),
            new ValidationPipeline(
                new PhpLintValidator(),
                new JsonSchemaValidator((string) $gridSchema, (string) $formSchema),
                new XmlXsdValidator(),
            ),
            new FormDefinitionBuilder(),
            new FileWriter(),
            $directoryList,
            $this->createStub(ComponentRegistrar::class),
        );
    }

    public function testDryRunReportsPlanAndValidates(): void
    {
        $command = $this->buildCommand($this->createStub(DirectoryList::class));

        $tester = new CommandTester($command);
        $tester->execute([
            'table' => 'qoliber_blog_post',
            '--module' => 'Vendor_Module',
            '--schema' => __DIR__ . '/../../_files/db_schema/blog_post.xml',
            '--dry-run' => true,
        ]);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $display = $tester->getDisplay();

        // The blog_post fixture's table is "qoliber_blog_post"; with --module=Vendor_Module
        // neither "vendor" nor "module" is a prefix of the table name, so nothing gets
        // stripped and the entity is derived as "QoliberBlogPost". This only appears if
        // entity derivation actually ran against THIS fixture's table name.
        self::assertStringContainsString('QoliberBlogPost', $display);

        // "title" is a plain varchar column in the fixture (not a FK/timestamp/boolean), so
        // it must map to a plain text form field and a text grid column.
        self::assertMatchesRegularExpression('/title\s+form=text\s+grid=text/', $display);

        // "store_id" carries a `foreign` constraint to store.store_id in the fixture, and
        // FieldMapper::KNOWN_FK_SOURCES maps the column name "store_id" to the
        // "nebula.store.view" option source. This exact line only appears if FK detection
        // AND the KNOWN_FK_SOURCES lookup both ran correctly against this fixture.
        self::assertMatchesRegularExpression(
            '/store_id\s+form=select\s+grid=text\s+source=nebula\.store\.view/',
            $display
        );
    }

    public function testGeneratesAndWritesFilesWithoutDryRun(): void
    {
        $directoryList = $this->createStub(DirectoryList::class);
        $directoryList->method('getRoot')->willReturn($this->tempRoot);

        $command = $this->buildCommand($directoryList);

        $tester = new CommandTester($command);
        $tester->execute([
            'table' => 'qoliber_blog_post',
            '--module' => 'Vendor_Module',
            '--schema' => __DIR__ . '/../../_files/db_schema/blog_post.xml',
        ]);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());

        $moduleDir = $this->tempRoot . '/app/code/Vendor/Module';
        self::assertFileExists($moduleDir . '/registration.php');
        self::assertFileExists($moduleDir . '/etc/di.xml');
        self::assertFileExists($moduleDir . '/Api/Data/QoliberBlogPostInterface.php');
        self::assertFileExists($moduleDir . '/view/adminhtml/grid/qoliber_blog_post_listing.json');
    }

    public function testDeriveTableFromModuleAndModel(): void
    {
        self::assertSame('vendor_module_post', GenerateCrudCommand::deriveTable('Vendor_Module', 'Post'));
        self::assertSame('vendor_module_blog_post', GenerateCrudCommand::deriveTable('Vendor_Module', 'BlogPost'));
    }

    public function testInteractiveModeFallsBackToPromptedTableWhenDerivedTableIsMissing(): void
    {
        $command = $this->buildCommand($this->createStub(DirectoryList::class));

        $tester = new CommandTester($command);
        // Prompts, in order: module, model, then the fallback table name (the
        // derived "vendor_module_post" doesn't exist in the blog_post fixture).
        $tester->setInputs(['Vendor_Module', 'Post', 'qoliber_blog_post']);
        $tester->execute([
            '--schema' => __DIR__ . '/../../_files/db_schema/blog_post.xml',
            '--dry-run' => true,
        ]);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $display = $tester->getDisplay();

        self::assertStringContainsString(
            'Derived table "vendor_module_post" was not found',
            $display
        );
        self::assertMatchesRegularExpression(
            '/Plan: Vendor_Module -> entity "Post" on table "qoliber_blog_post"/',
            $display
        );
    }

    /**
     * The "stress" golden fixture's table has a column literally named "data",
     * which collides with DataObject::getData()/setData(). The command must
     * surface a one-line warning naming the affected column(s) so the module
     * author knows to reach it via getData('data') instead.
     */
    public function testDryRunWarnsAboutReservedAccessorColumns(): void
    {
        $command = $this->buildCommand($this->createStub(DirectoryList::class));

        $tester = new CommandTester($command);
        $tester->execute([
            'table' => 'vendor_module_widget',
            '--module' => 'Vendor_Module',
            '--schema' => __DIR__ . '/../../_files/golden/stress/db_schema.xml',
            '--dry-run' => true,
        ]);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString(
            'Typed accessors skipped for column(s) reserved by DataObject/AbstractModel: data',
            $tester->getDisplay()
        );
    }

    public function testNonInteractiveRunWithoutTableFailsCleanly(): void
    {
        $command = $this->buildCommand($this->createStub(DirectoryList::class));

        $tester = new CommandTester($command);
        $tester->execute([
            '--module' => 'Vendor_Module',
            '--schema' => __DIR__ . '/../../_files/db_schema/blog_post.xml',
            '--dry-run' => true,
        ], ['interactive' => false]);

        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('table', $tester->getDisplay());
    }

    public function testRejectsUnknownColumnReferencedByFlags(): void
    {
        $command = $this->buildCommand($this->createStub(DirectoryList::class));

        $tester = new CommandTester($command);
        $tester->execute([
            'table' => 'qoliber_blog_post',
            '--module' => 'Vendor_Module',
            '--schema' => __DIR__ . '/../../_files/db_schema/blog_post.xml',
            '--exclude' => 'not_a_real_column',
            '--dry-run' => true,
        ], ['interactive' => false]);

        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Unknown column', $tester->getDisplay());
        self::assertStringContainsString('not_a_real_column', $tester->getDisplay());
    }

    public function testRejectsMalformedSelectEntry(): void
    {
        $command = $this->buildCommand($this->createStub(DirectoryList::class));

        $tester = new CommandTester($command);
        $tester->execute([
            'table' => 'qoliber_blog_post',
            '--module' => 'Vendor_Module',
            '--schema' => __DIR__ . '/../../_files/db_schema/blog_post.xml',
            '--select' => 'title_missing_the_colon',
            '--dry-run' => true,
        ], ['interactive' => false]);

        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Malformed --select', $tester->getDisplay());
    }
}
