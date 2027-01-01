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

        $stored = [1 => ['field', []], 2 => ['select', [21, 22]], 3 => ['field', []]];

        $this->assertSame($changes, (new CustomOptionPriceCheck(new PriceRows(), $resource))->changesPrice(
            $this->options($options),
            $this->options($stored)
        ));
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
