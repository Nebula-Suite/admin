<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The restore pointer columns of `nebula_media_asset` were renamed, and declarative schema turns a
 * rename into add column, copy, drop column. Any one of those steps going missing loses every
 * merchant's preserved originals without a test failing, so the declaration is asserted directly.
 */
class SchemaRenameTest extends TestCase
{
    private const RENAMES = [
        'path' => ['backup_path', 'original_copy_path'],
        'timestamp' => ['backup_created_at', 'original_copy_at'],
    ];

    private \SimpleXMLElement $table;

    /** @var array<string, array<string, bool>> */
    private array $whitelist;

    protected function setUp(): void
    {
        $xml = simplexml_load_file(__DIR__ . '/../../etc/db_schema.xml');
        $this->assertNotFalse($xml, 'etc/db_schema.xml did not parse.');
        $found = $xml->xpath('//table[@name="nebula_media_asset"]');
        $this->assertNotEmpty($found, 'nebula_media_asset is not declared.');
        $this->table = $found[0];

        $this->whitelist = json_decode(
            (string) file_get_contents(__DIR__ . '/../../etc/db_schema_whitelist.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function renames(): array
    {
        return self::RENAMES;
    }

    #[DataProvider('renames')]
    public function testTheNewColumnCarriesTheOldDataOver(string $old, string $new): void
    {
        $column = $this->table->xpath('column[@name="' . $new . '"]');
        $this->assertNotEmpty($column, "$new is not declared.");
        $this->assertSame("migrateDataFrom($old)", (string) $column[0]['onCreate']);
    }

    #[DataProvider('renames')]
    public function testTheOldColumnIsNoLongerDeclared(string $old, string $new): void
    {
        $this->assertEmpty($this->table->xpath('column[@name="' . $old . '"]'));
    }

    /**
     * Declarative schema only drops a column it can see in the whitelist, so the old name must stay
     * there or it survives as an orphan beside the new one.
     */
    #[DataProvider('renames')]
    public function testTheWhitelistNamesBothColumns(string $old, string $new): void
    {
        $columns = $this->whitelist['nebula_media_asset']['column'];
        $this->assertArrayHasKey($old, $columns);
        $this->assertArrayHasKey($new, $columns);
    }
}
