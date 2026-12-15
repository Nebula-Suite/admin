<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit\Model\Validation;

use PHPUnit\Framework\TestCase;
use Nebula\CrudGenerator\Model\Generator\FormDefinitionBuilder;
use Nebula\CrudGenerator\Model\Generator\GeneratedFile;
use Nebula\CrudGenerator\Model\Generator\GridDefinitionBuilder;
use Nebula\CrudGenerator\Model\Mapping\FieldMapper;
use Nebula\CrudGenerator\Model\Mapping\GeneratorOptions;
use Nebula\CrudGenerator\Model\Mapping\PhpTypeMapper;
use Nebula\CrudGenerator\Model\Plan\CrudPlan;
use Nebula\CrudGenerator\Model\Plan\CrudPlanFactory;
use Nebula\CrudGenerator\Model\Schema\ColumnDefinition;
use Nebula\CrudGenerator\Model\Schema\TableDefinition;
use Nebula\CrudGenerator\Model\Generator\Xml\AclXmlBuilder;
use Nebula\CrudGenerator\Model\Generator\Xml\DiXmlBuilder;
use Nebula\CrudGenerator\Model\Generator\Xml\LayoutXmlBuilder;
use Nebula\CrudGenerator\Model\Generator\Xml\MenuXmlBuilder;
use Nebula\CrudGenerator\Model\Generator\Xml\ModuleXmlBuilder;
use Nebula\CrudGenerator\Model\Generator\Xml\RoutesXmlBuilder;
use Nebula\CrudGenerator\Model\Validation\JsonSchemaValidator;
use Nebula\CrudGenerator\Model\Validation\PhpLintValidator;
use Nebula\CrudGenerator\Model\Validation\ValidationResult;
use Nebula\CrudGenerator\Model\Validation\XmlXsdValidator;

class ValidatorsTest extends TestCase
{
    public function testPhpLintPassesValidAndFailsBroken(): void
    {
        $good = new GeneratedFile('A.php', "<?php\n\$x = 1;\n", 'php');
        $bad = new GeneratedFile('B.php', "<?php\n\$x = ;\n", 'php');

        self::assertTrue((new PhpLintValidator())->validate([$good])->isValid());

        $result = (new PhpLintValidator())->validate([$bad]);
        self::assertFalse($result->isValid());
        self::assertSame('B.php', $result->issues()[0]['path']);
    }

    public function testValidationResultMergeCombinesIssues(): void
    {
        $a = new ValidationResult();
        $a->addIssue('A.php', 'first issue');
        $b = new ValidationResult();
        $b->addIssue('B.php', 'second issue');

        $a->merge($b);

        self::assertFalse($a->isValid());
        self::assertCount(2, $a->issues());
        self::assertSame('A.php', $a->issues()[0]['path']);
        self::assertSame('B.php', $a->issues()[1]['path']);
    }

    public function testXmlWellFormednessFailsBrokenXml(): void
    {
        $bad = new GeneratedFile('etc/di.xml', '<config><preference></config>', 'xml');
        self::assertFalse((new XmlXsdValidator())->validate([$bad])->isValid());
    }

    /**
     * Proves the XSD-validation branch of XmlXsdValidator::validate() actually
     * runs schemaValidate() (not just loadXML well-formedness) when a
     * urnResolver is supplied. Uses a tiny local fixture schema instead of a
     * real Magento XSD so the assertion doesn't depend on the parent Magento
     * install layout.
     */
    public function testXsdValidationCatchesSchemaViolationsWhenResolverIsSupplied(): void
    {
        $fixtureDir = __DIR__ . '/../../_files/xsd';
        $xsdPath = $fixtureDir . '/widget.xsd';
        $resolver = static fn (string $urn): ?string => $urn === 'urn:qoliber:test:widget.xsd' ? $xsdPath : null;

        $valid = new GeneratedFile(
            'valid.xml',
            (string) file_get_contents($fixtureDir . '/valid.xml'),
            'xml'
        );
        $invalid = new GeneratedFile(
            'invalid.xml',
            (string) file_get_contents($fixtureDir . '/invalid.xml'),
            'xml'
        );

        $validator = new XmlXsdValidator($resolver);

        $validResult = $validator->validate([$valid]);
        self::assertTrue(
            $validResult->isValid(),
            'Schema-conformant XML unexpectedly failed: ' . implode('; ', array_column($validResult->issues(), 'message'))
        );

        $invalidResult = $validator->validate([$invalid]);
        self::assertFalse($invalidResult->isValid(), 'Well-formed but schema-violating XML should fail XSD validation');
        self::assertSame('invalid.xml', $invalidResult->issues()[0]['path']);
        self::assertStringContainsString('XSD validation failed', $invalidResult->issues()[0]['message']);
    }

    /**
     * BEST EFFORT integration check: validates the ACTUAL generated module.xml,
     * di.xml, acl.xml, menu.xml, routes.xml, and layout XML against the REAL
     * Magento XSDs shipped in the parent Magento install's vendor/ tree, using
     * the real Magento\Framework\Config\Dom\UrnResolver (the exact class
     * ModuleXmlXsdValidator wraps for production). This is what actually proves
     * generated output is XSD-valid, not just that the validator mechanism
     * works. di.xml's config.xsd and the layout page_configuration.xsd both use
     * <xs:redefine>/<xs:include> of other urn-addressed schemas, which is why
     * XmlXsdValidator registers a libxml external entity loader.
     */
    public function testGeneratedXmlPassesRealMagentoXsds(): void
    {
        if (!class_exists(\Magento\Framework\Config\Dom\UrnResolver::class)) {
            self::markTestSkipped('Magento\\Framework\\Config\\Dom\\UrnResolver not reachable from this bootstrap.');
        }

        $urnResolver = new \Magento\Framework\Config\Dom\UrnResolver();
        try {
            $urnResolver->getRealPath('urn:magento:framework:Module/etc/module.xsd');
        } catch (\Throwable) {
            self::markTestSkipped('Real Magento module.xsd not reachable from this bootstrap.');
        }

        $plan = $this->plan();
        $files = [
            (new ModuleXmlBuilder())->build($plan),
            (new DiXmlBuilder())->build($plan),
            (new AclXmlBuilder())->build($plan),
            (new MenuXmlBuilder())->build($plan),
            (new RoutesXmlBuilder())->build($plan),
            (new LayoutXmlBuilder())->buildIndex($plan),
            (new LayoutXmlBuilder())->buildEdit($plan),
        ];

        $validator = new XmlXsdValidator(
            static fn (string $urn): ?string => $urnResolver->getRealPath($urn)
        );

        $result = $validator->validate($files);

        self::assertTrue($result->isValid(), 'Generated XML failed real Magento XSD validation: ' . implode('; ', array_map(
            static fn (array $issue): string => $issue['path'] . ' -> ' . $issue['message'],
            $result->issues()
        )));
    }

    public function testJsonSchemaValidatesGridDefinition(): void
    {
        // Test/Unit/Model/Validation -> ... -> src -> module-nebula-component/schemas
        $gridSchema = __DIR__ . '/../../../../../module-nebula-component/schemas/grid.schema.json';
        $formSchema = __DIR__ . '/../../../../../module-nebula-component/schemas/form.schema.json';
        if (!is_readable($gridSchema)) {
            self::markTestSkipped('grid.schema.json not reachable from the test path; adjust the relative path.');
        }
        $validGrid = new GeneratedFile(
            'view/adminhtml/grid/x_listing.json',
            (string) file_get_contents(__DIR__ . '/../../_files/json/valid_grid.json'),
            'json'
        );
        $result = (new JsonSchemaValidator($gridSchema, $formSchema))->validate([$validGrid]);
        self::assertTrue($result->isValid(), implode('; ', array_column($result->issues(), 'message')));
    }

    /**
     * Enhancement: prove the actually-generated grid + form definitions (from Task 13/14's
     * GridDefinitionBuilder/FormDefinitionBuilder, run through a real CrudPlan) conform to
     * the real Nebula schemas shipped under NebulaComponent/schemas/. This is an integration
     * check across earlier tasks' output, not just a fixture-based unit check of the
     * validator itself.
     */
    public function testGeneratedGridAndFormPassRealSchema(): void
    {
        $gridSchema = __DIR__ . '/../../../../../module-nebula-component/schemas/grid.schema.json';
        $formSchema = __DIR__ . '/../../../../../module-nebula-component/schemas/form.schema.json';
        if (!is_readable($gridSchema) || !is_readable($formSchema)) {
            self::markTestSkipped('Nebula schemas not reachable from the test path; adjust the relative path.');
        }

        $plan = $this->plan();
        $gridFile = (new GridDefinitionBuilder())->build($plan);
        $formFile = (new FormDefinitionBuilder())->build($plan);

        $result = (new JsonSchemaValidator($gridSchema, $formSchema))->validate([$gridFile, $formFile]);

        self::assertTrue(
            $result->isValid(),
            'Generated grid/form definitions failed real Nebula schema validation: ' . implode('; ', array_map(
                static fn (array $issue): string => $issue['path'] . ' -> ' . $issue['message'],
                $result->issues()
            ))
        );
    }

    private function plan(): CrudPlan
    {
        // `published_at` (a datetime column that is NOT created_at/updated_at) maps to a
        // `datetime` FORM field, so this test locks the contract that the real form.schema.json
        // accepts `datetime`. (created_at is excluded from the form, which is why an earlier
        // gap let a datetime-in-form nonconformity through.)
        $table = new TableDefinition('vendor_module_post', [
            'post_id'      => new ColumnDefinition('post_id', 'int', false, true),
            'title'        => new ColumnDefinition('title', 'varchar', false, false, 255),
            'content'      => new ColumnDefinition('content', 'text', true, false),
            'published_at' => new ColumnDefinition('published_at', 'datetime', false, false),
            'created_at'   => new ColumnDefinition('created_at', 'timestamp', false, false),
        ], 'post_id');
        return (new CrudPlanFactory(new FieldMapper(new PhpTypeMapper())))
            ->create($table, new GeneratorOptions('Vendor_Module'));
    }
}
