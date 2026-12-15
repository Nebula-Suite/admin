<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model\Component;

use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\Component\KeyNameBaseline;

/**
 * The ledger's two load-bearing properties: an entry excuses exactly the triple it
 * names, and an unused entry is stale and reported rather than silently kept.
 *
 * Those are exercised against a fixture ledger rather than the shipped one, because the
 * shipped one is empty as of #208 and an empty ledger cannot demonstrate either property.
 * A separate case pins the shipped file itself, so an entry cannot be added back without
 * this suite saying so.
 */
class KeyNameBaselineTest extends TestCase
{
    private const SHIPPED = __DIR__ . '/../../../../Model/Component/key-name-baseline.json';

    private string $fixture = '';

    protected function tearDown(): void
    {
        if ($this->fixture !== '' && file_exists($this->fixture)) {
            unlink($this->fixture);
        }
    }

    /**
     * A ledger file holding the two entries these cases need.
     *
     * @return string path to the fixture
     */
    private function ledger(): string
    {
        $this->fixture = tempnam(sys_get_temp_dir(), 'key-name-baseline') ?: '';
        file_put_contents($this->fixture, json_encode(['entries' => [
            [
                'definition' => 'form/store_group_edit.json',
                'pointer' => '#/fieldsets/general/fields',
                'key' => 'group[group_id]',
                'reason' => 'fixture',
            ],
            [
                'definition' => 'form/product_attribute_edit.json',
                'pointer' => '#/fieldsets/properties/fields',
                'key' => 'frontend_label[0]',
                'reason' => 'fixture',
            ],
        ]]));

        return $this->fixture;
    }

    /**
     * @param string $key field key the violation names
     * @param string $pointer JSON pointer the violation sits at
     * @return array{pointer: string, key: string, pattern: string}
     */
    private function violation(string $key, string $pointer = '#/fieldsets/general/fields'): array
    {
        return ['pointer' => $pointer, 'key' => $key, 'pattern' => '^[a-z][a-z0-9_]*$'];
    }

    public function testALedgeredViolationIsExcusedAndANewOneIsNot(): void
    {
        $baseline = new KeyNameBaseline($this->ledger());

        $remaining = $baseline->filter('form/store_group_edit.json', [
            $this->violation('group[group_id]'),
            $this->violation('Fresh-Violation'),
        ]);

        self::assertCount(1, $remaining);
        self::assertSame('Fresh-Violation', $remaining[0]['key']);
    }

    public function testAnEntryExcusesOnlyItsOwnDefinition(): void
    {
        $baseline = new KeyNameBaseline($this->ledger());

        $remaining = $baseline->filter('form/some_other_form.json', [
            $this->violation('group[group_id]'),
        ]);

        self::assertCount(1, $remaining, 'An entry leaked to a definition it does not name.');
    }

    public function testEveryUnusedEntryIsReportedStale(): void
    {
        $baseline = new KeyNameBaseline($this->ledger());

        $stale = $baseline->staleEntries();

        self::assertCount(2, $stale, 'With no entry used, every entry must be reported stale.');
        self::assertStringContainsString('remove the entry in the same change', $stale[0]);
    }

    public function testAUsedEntryIsNotStale(): void
    {
        $baseline = new KeyNameBaseline($this->ledger());
        $baseline->filter('form/product_attribute_edit.json', [
            ['pointer' => '#/fieldsets/properties/fields', 'key' => 'frontend_label[0]', 'pattern' => 'x'],
        ]);

        self::assertCount(1, $baseline->staleEntries());
    }

    public function testTheShippedLedgerIsEmpty(): void
    {
        $decoded = json_decode((string) file_get_contents(self::SHIPPED), true);

        self::assertIsArray($decoded);
        self::assertSame(
            [],
            $decoded['entries'] ?? null,
            'The ledger is empty as of #208. An entry here means a key-name violation shipped: '
            . 'say on the entry why it cannot be fixed, rather than adding it to make a red go green.'
        );
    }
}
