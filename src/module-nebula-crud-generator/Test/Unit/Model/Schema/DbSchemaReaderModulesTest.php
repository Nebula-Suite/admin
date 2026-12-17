<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit\Model\Schema;

use PHPUnit\Framework\TestCase;
use Nebula\CrudGenerator\Model\Schema\DbSchemaReader;

class DbSchemaReaderModulesTest extends TestCase
{
    /** @var string[] */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = [];
        parent::tearDown();
    }

    public function testFindsTableAcrossCandidatePaths(): void
    {
        $missing = __DIR__ . '/../../_files/db_schema/composite_pk.xml';
        $hit = __DIR__ . '/../../_files/db_schema/blog_post.xml';
        $resolution = (new DbSchemaReader())->readFromModules('qoliber_blog_post', [
            'Vendor_Missing' => $missing,
            'Vendor_Hit' => $hit,
        ]);
        self::assertSame('qoliber_blog_post', $resolution->table->name);
    }

    public function testSurfacesOwningModuleForMatchedPath(): void
    {
        $hit = __DIR__ . '/../../_files/db_schema/blog_post.xml';
        $resolution = (new DbSchemaReader())->readFromModules('qoliber_blog_post', [
            'Vendor_BlogOwner' => $hit,
        ]);
        self::assertSame('Vendor_BlogOwner', $resolution->ownerModule);
    }

    public function testThrowsWhenNoPathContainsTable(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new DbSchemaReader())->readFromModules('nope', [
            'Vendor_Hit' => __DIR__ . '/../../_files/db_schema/blog_post.xml',
        ]);
    }

    /**
     * Magento's declarative schema is the MERGED union of every module's
     * db_schema.xml: a later module (in load order) can extend a table another
     * module declared. readFromModules() must fold ALL declaring modules, not
     * return on the first match.
     *
     * Module A declares the base table (pk + 2 columns). Module B, loaded after
     * A, adds a 3rd column, adds a foreign key on it, and soft-deletes one of
     * A's columns via disabled="true". The merged TableDefinition must contain
     * the surviving + added columns (the disabled one gone), the added FK, the
     * PK from A, and record A as the owner (base declaration).
     */
    public function testMergesTableAcrossModulesInLoadOrder(): void
    {
        $moduleA = $this->writeSchema(<<<'XML'
<?xml version="1.0"?>
<schema xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:noNamespaceSchemaLocation="urn:magento:framework:Setup/Declaration/Schema/etc/schema.xsd">
    <table name="vendor_shared_entity" resource="default" engine="innodb" comment="Shared Entity">
        <column xsi:type="int" name="entity_id" unsigned="true" nullable="false" identity="true" comment="Entity ID"/>
        <column xsi:type="varchar" name="name" nullable="false" length="255" comment="Name"/>
        <column xsi:type="varchar" name="legacy_code" nullable="true" length="64" comment="Legacy Code"/>
        <constraint xsi:type="primary" referenceId="PRIMARY">
            <column name="entity_id"/>
        </constraint>
    </table>
</schema>
XML);

        // Module B extends the SAME table declared by A: adds store_id + a FK on
        // it, and soft-deletes A's legacy_code column.
        $moduleB = $this->writeSchema(<<<'XML'
<?xml version="1.0"?>
<schema xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:noNamespaceSchemaLocation="urn:magento:framework:Setup/Declaration/Schema/etc/schema.xsd">
    <table name="vendor_shared_entity" resource="default" engine="innodb">
        <column xsi:type="smallint" name="store_id" unsigned="true" nullable="false" comment="Store"/>
        <column xsi:type="varchar" name="legacy_code" disabled="true"/>
        <constraint xsi:type="foreign" referenceId="VENDOR_SHARED_ENTITY_STORE_ID_STORE_STORE_ID"
                    table="vendor_shared_entity" column="store_id"
                    referenceTable="store" referenceColumn="store_id" onDelete="CASCADE"/>
    </table>
</schema>
XML);

        // A readable schema file that does NOT declare the table, placed first,
        // to prove the owner is the first module that DECLARES the table, not
        // merely the first readable candidate.
        $unrelated = __DIR__ . '/../../_files/db_schema/blog_post.xml';

        $resolution = (new DbSchemaReader())->readFromModules('vendor_shared_entity', [
            'Vendor_Unrelated' => $unrelated,
            'Vendor_A' => $moduleA,
            'Vendor_B' => $moduleB,
        ]);

        $table = $resolution->table;

        // Owner is A (base declaration), not the unrelated leading file.
        self::assertSame('Vendor_A', $resolution->ownerModule);

        // Columns: A's entity_id + name survive, B's store_id is appended, and
        // A's legacy_code is removed by B's disabled="true". Declaration order is
        // preserved with the addition appended.
        self::assertSame(['entity_id', 'name', 'store_id'], array_keys($table->columns));
        self::assertNull($table->getColumn('legacy_code'));

        // Added column carries B's attributes.
        $storeId = $table->getColumn('store_id');
        self::assertNotNull($storeId);
        self::assertSame('smallint', $storeId->xsiType);

        // PK comes from A's base declaration.
        self::assertSame('entity_id', $table->primaryKey);

        // FK added by B is present and resolvable by column.
        $fk = $table->foreignKeyFor('store_id');
        self::assertNotNull($fk);
        self::assertSame('store', $fk['referenceTable']);
        self::assertSame('store_id', $fk['referenceColumn']);
        self::assertCount(1, $table->foreignKeys);
    }

    /**
     * When a later module redeclares an existing column (not disabled), its
     * attributes win but the column keeps its original position (Magento's
     * last-wins within load order).
     */
    public function testLaterModuleRedeclarationWinsAndKeepsColumnPosition(): void
    {
        $moduleA = $this->writeSchema(<<<'XML'
<?xml version="1.0"?>
<schema xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:noNamespaceSchemaLocation="urn:magento:framework:Setup/Declaration/Schema/etc/schema.xsd">
    <table name="vendor_shared_entity" resource="default" engine="innodb">
        <column xsi:type="int" name="entity_id" nullable="false" identity="true"/>
        <column xsi:type="varchar" name="title" nullable="false" length="128"/>
        <column xsi:type="text" name="body" nullable="true"/>
        <constraint xsi:type="primary" referenceId="PRIMARY">
            <column name="entity_id"/>
        </constraint>
    </table>
</schema>
XML);

        $moduleB = $this->writeSchema(<<<'XML'
<?xml version="1.0"?>
<schema xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:noNamespaceSchemaLocation="urn:magento:framework:Setup/Declaration/Schema/etc/schema.xsd">
    <table name="vendor_shared_entity" resource="default" engine="innodb">
        <column xsi:type="varchar" name="title" nullable="false" length="512"/>
    </table>
</schema>
XML);

        $resolution = (new DbSchemaReader())->readFromModules('vendor_shared_entity', [
            'Vendor_A' => $moduleA,
            'Vendor_B' => $moduleB,
        ]);

        // Position preserved (title stays in the middle, not re-appended).
        self::assertSame(['entity_id', 'title', 'body'], array_keys($resolution->table->columns));
        // Later module's length wins.
        self::assertSame(512, $resolution->table->getColumn('title')->length);
    }

    private function writeSchema(string $xml): string
    {
        $path = tempnam(sys_get_temp_dir(), 'crudgen_schema_') . '.xml';
        file_put_contents($path, $xml);
        $this->tempFiles[] = $path;
        return $path;
    }
}
