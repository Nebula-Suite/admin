<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DataObject;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Nebula\Roles\Model\CustomOptionPriceCheck;
use Nebula\Roles\Model\PriceRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Options 1 and 2 are free at the opened store view; 1 and value 21 have a price at another one. */
final class CustomOptionPriceCheckTest extends TestCase
{
    private const STORED = [1 => ['field', []], 2 => ['select', [21, 22]], 3 => ['field', []]];

    /**
     * @return array<string, array{0: array<int, array{0: string, 1: int[]}>, 1: bool}>
     */
    public static function saves(): array
    {
        $field = [1 => ['field', []]];
        $select = [2 => ['select', [21, 22]]];

        return [
            'unchanged' => [$field + $select + [3 => ['field', []]], false],
            'an option without a price gone' => [$field + $select, false],
            'an option priced elsewhere gone' => [$select, true],
            'an option priced elsewhere of another kind' => [[1 => ['date', []]] + $select, true],
            'a value without a price gone' => [$field + [2 => ['select', [21]]], false],
            'a value priced elsewhere gone' => [$field + [2 => ['select', [22]]], true],
        ];
    }

    /**
     * @param array<int, array{0: string, 1: int[]}> $options kind and value ids by option id
     */
    #[DataProvider('saves')]
    public function testPricesOfOtherStoreViewsStay(array $options, bool $changes): void
    {
        $this->assertSame($changes, $this->changesPrice($this->options($options)));
    }

    /**
     * Core saves the entries one after the other, so the last one counts and each can remove rows.
     *
     * @return array<string, array{0: array<int, array<string, mixed>>, 1: bool}>
     */
    public static function extraEntries(): array
    {
        return [
            'an option again' => [[['option_id' => 3, 'type' => 'field']], true],
            'an option again, written differently' => [[['option_id' => '03', 'type' => 'field']], true],
            'a value again in a new option' => [
                [['type' => 'select', 'values' => [['option_type_id' => 22], ['option_type_id' => 22]]]],
                true,
            ],
            'two new options with new values' => [
                [
                    ['type' => 'select', 'values' => [['price' => 0], ['option_type_id' => '', 'price' => 0]]],
                    ['option_id' => '', 'type' => 'field'],
                ],
                false,
            ],
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     */
    #[DataProvider('extraEntries')]
    public function testAnEntryMayNotBeRepeated(array $entries, bool $changes): void
    {
        $extra = array_map(static fn (array $data): DataObject => new DataObject($data), $entries);

        $this->assertSame($changes, $this->changesPrice([...$this->options(self::STORED), ...$extra]));
    }

    public function testThePriceScopeOfAnOptionStays(): void
    {
        $options = $this->options(self::STORED);
        $options[0]->setData('scope', ['price' => '1']);

        $this->assertTrue($this->changesPrice($options));
    }

    /**
     * @param DataObject[] $options
     */
    private function changesPrice(array $options): bool
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('join')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchCol')->willReturn(['1']);
        $connection->method('fetchPairs')->willReturn(['21' => '2']);
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);

        return (new CustomOptionPriceCheck(new PriceRows(), $resource))
            ->changesPrice($options, $this->options(self::STORED));
    }

    /**
     * @param array<int, array{0: string, 1: int[]}> $options
     * @return DataObject[]
     */
    private function options(array $options): array
    {
        $objects = [];

        foreach ($options as $id => [$kind, $valueIds]) {
            $values = array_map(static fn (int $valueId): array => ['option_type_id' => $valueId, 'price' => 0], $valueIds);
            $objects[] = new DataObject(['option_id' => $id, 'type' => $kind, 'price' => 0, 'values' => $values]);
        }

        return $objects;
    }
}
