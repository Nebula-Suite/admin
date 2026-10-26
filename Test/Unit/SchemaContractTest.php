<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The parts of `db_schema.xml` that are security properties rather than storage details.
 *
 * Declarative schema is applied by `setup:upgrade`, so a constraint removed here is not a test
 * failure anywhere: it is an index that quietly stops existing on the next deploy. These assertions
 * read the declaration, which is the mechanism, because the alternative oracle (query the live
 * database) needs an install and would only ever be true of the machine that ran it.
 */
class SchemaContractTest extends TestCase
{
    private \SimpleXMLElement $schema;

    protected function setUp(): void
    {
        $xml = simplexml_load_file(__DIR__ . '/../../etc/db_schema.xml');
        $this->assertNotFalse($xml, 'etc/db_schema.xml did not parse.');
        $this->schema = $xml;
    }

    /**
     * The control: the table this module's whole authentication path resolves against is declared
     * at all. Without it, the assertions below would be vacuously true of a missing table.
     */
    public function testTheCredentialTableIsDeclared(): void
    {
        $this->assertNotNull($this->table('admin_passkey_credential'));
    }

    /**
     * `getByCredentialId()` resolves an assertion by loading on this column and takes the first
     * row. Two rows sharing a value make that lookup ambiguous, and `excludeCredentials` is a hint
     * the browser is asked to honour rather than something the server enforces. Without this
     * constraint a user could register a credential ID already belonging to another administrator
     * and break their sign-in.
     */
    public function testCredentialIdIsUnique(): void
    {
        $table = $this->table('admin_passkey_credential');
        $this->assertNotNull($table);

        $uniqueOnCredentialId = false;
        foreach ($table->children() as $name => $node) {
            if ($name !== 'constraint') {
                continue;
            }
            $type = (string) $node->attributes('xsi', true)['type'];
            if ($type !== 'unique') {
                continue;
            }
            $columns = [];
            foreach ($node->column as $column) {
                $columns[] = (string) $column['name'];
            }
            if ($columns === ['credential_id']) {
                $uniqueOnCredentialId = true;
            }
        }

        $this->assertTrue(
            $uniqueOnCredentialId,
            'credential_id must carry a unique constraint, or one user can shadow another\'s '
            . 'credential and break their sign-in.'
        );
    }

    /**
     * MySQL will not accept a single-column unique index wider than 3072 bytes, which is 768 utf8mb4
     * characters. Widening this column back towards the 1024 it started at makes `setup:upgrade`
     * fail on a live install rather than here, which is the wrong place to find out.
     */
    public function testCredentialIdIsNarrowEnoughToIndex(): void
    {
        $length = null;
        foreach ($this->table('admin_passkey_credential')->column as $column) {
            if ((string) $column['name'] === 'credential_id') {
                $length = (int) $column['length'];
            }
        }

        $this->assertNotNull($length, 'credential_id is not declared.');
        $this->assertLessThanOrEqual(
            768,
            $length,
            'A utf8mb4 column wider than 768 characters cannot carry a unique index.'
        );
    }

    /**
     * Removing an administrator has to remove their authenticators with them. Without the cascade
     * the rows outlive the account, and `admin_user_id` then points at nothing.
     */
    public function testDeletingAnAdminUserRemovesTheirCredentials(): void
    {
        $cascades = false;
        foreach ($this->table('admin_passkey_credential')->children() as $name => $node) {
            if ($name !== 'constraint') {
                continue;
            }
            if ((string) $node->attributes('xsi', true)['type'] !== 'foreign') {
                continue;
            }
            if (
                (string) $node['referenceTable'] === 'admin_user'
                && strtoupper((string) $node['onDelete']) === 'CASCADE'
            ) {
                $cascades = true;
            }
        }

        $this->assertTrue($cascades, 'Credentials must be deleted with the admin user that owns them.');
    }

    /**
     * The control for the two assertions below: both admin TOTP tables are declared at all.
     *
     * Without this the constraint assertions would be vacuously true of a missing table, which is
     * the failure mode a scope that matches nothing always has.
     */
    public function testTheAdminTwoStepTablesAreDeclared(): void
    {
        $this->assertNotNull($this->table('admin_totp_secret'));
        $this->assertNotNull($this->table('admin_totp_recovery_code'));
    }

    /**
     * One secret per administrator.
     *
     * Two rows would mean two valid second factors on one account, only one of which the
     * administrator knows they have, and `startEnrolment()` writes with `insertOnDuplicate`, which
     * needs this constraint to be the thing it collides with. Without it the "replace an abandoned
     * enrolment" path silently becomes "add a second secret", and the old one keeps working.
     */
    public function testAnAdministratorCanOnlyHaveOneSecret(): void
    {
        $this->assertTrue(
            $this->hasUniqueOn('admin_totp_secret', 'admin_user_id'),
            'admin_totp_secret must be unique on admin_user_id.'
        );
    }

    /**
     * Deleting an administrator takes their second factor and recovery codes with them.
     *
     * The same reason the credentials cascade, with one more: admin user ids are reused on some
     * installs, and a recovery code that outlived its account is a code that unlocks whoever
     * inherits the id.
     */
    #[DataProvider('adminTwoStepTables')]
    public function testDeletingAnAdminUserRemovesTheirSecondFactor(string $table): void
    {
        $this->assertTrue(
            $this->cascadesFrom($table, 'admin_user'),
            $table . ' must be deleted with the admin user that owns it.'
        );
    }

    /**
     * @return array<string, string[]>
     */
    public static function adminTwoStepTables(): array
    {
        return [
            'secret' => ['admin_totp_secret'],
            'recovery codes' => ['admin_totp_recovery_code'],
        ];
    }

    private function hasUniqueOn(string $table, string $column): bool
    {
        $node = $this->table($table);
        if ($node === null) {
            return false;
        }

        foreach ($node->children() as $name => $child) {
            if ($name !== 'constraint') {
                continue;
            }
            if ((string) $child->attributes('xsi', true)['type'] !== 'unique') {
                continue;
            }
            $columns = [];
            foreach ($child->column as $each) {
                $columns[] = (string) $each['name'];
            }
            if ($columns === [$column]) {
                return true;
            }
        }

        return false;
    }

    private function cascadesFrom(string $table, string $referenceTable): bool
    {
        $node = $this->table($table);
        if ($node === null) {
            return false;
        }

        foreach ($node->children() as $name => $child) {
            if ($name !== 'constraint') {
                continue;
            }
            if ((string) $child->attributes('xsi', true)['type'] !== 'foreign') {
                continue;
            }
            if (
                (string) $child['referenceTable'] === $referenceTable
                && strtoupper((string) $child['onDelete']) === 'CASCADE'
            ) {
                return true;
            }
        }

        return false;
    }

    private function table(string $name): ?\SimpleXMLElement
    {
        foreach ($this->schema->table as $table) {
            if ((string) $table['name'] === $name) {
                return $table;
            }
        }

        return null;
    }
}
