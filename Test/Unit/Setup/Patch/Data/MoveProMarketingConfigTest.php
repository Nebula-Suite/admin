<?php

declare(strict_types=1);

namespace Nebula\Upgrade\Test\Unit\Setup\Patch\Data;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Nebula\Upgrade\Setup\Patch\Data\MoveProMarketingConfig;
use PHPUnit\Framework\TestCase;

class MoveProMarketingConfigTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $inserted = [];

    public function testCopiesEveryScopeToTheNewPathAndKeepsTheOldRows(): void
    {
        $this->applyPatch([
            ['scope' => 'default', 'scope_id' => 0, 'path' => 'nebula_pro_marketing/general/message', 'value' => 'Hi'],
            ['scope' => 'stores', 'scope_id' => 2, 'path' => 'nebula_pro_marketing/general/url', 'value' => 'https://x.test'],
        ], []);

        $this->assertSame([
            ['scope' => 'default', 'scope_id' => 0, 'path' => 'nebula_upgrade/general/message', 'value' => 'Hi'],
            ['scope' => 'stores', 'scope_id' => 2, 'path' => 'nebula_upgrade/general/url', 'value' => 'https://x.test'],
        ], $this->inserted);
    }

    public function testSkipsATargetThatAlreadyExistsInTheSameScope(): void
    {
        $this->applyPatch([
            ['scope' => 'default', 'scope_id' => 0, 'path' => 'nebula_pro_marketing/general/message', 'value' => 'Old'],
            ['scope' => 'websites', 'scope_id' => 1, 'path' => 'nebula_pro_marketing/general/message', 'value' => 'Site'],
        ], ['default|0|nebula_upgrade/general/message']);

        $this->assertSame([
            ['scope' => 'websites', 'scope_id' => 1, 'path' => 'nebula_upgrade/general/message', 'value' => 'Site'],
        ], $this->inserted);
    }

    public function testDoesNothingWithoutOldRows(): void
    {
        $this->applyPatch([], []);

        $this->assertSame([], $this->inserted);
    }

    /**
     * @param array<int, array<string, mixed>> $oldRows
     * @param array<int, string> $existing Keys of scope|scope_id|path already saved.
     */
    private function applyPatch(array $oldRows, array $existing): void
    {
        $this->inserted = [];
        $conditions = [];
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnCallback(
            function (string $condition, mixed $value) use ($select, &$conditions) {
                $conditions[explode(' ', $condition)[0]] = $value;
                return $select;
            }
        );

        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturnCallback(function () use ($select, &$conditions) {
            $conditions = [];
            return $select;
        });
        $connection->method('fetchAll')->willReturn($oldRows);
        $connection->method('fetchOne')->willReturnCallback(
            function () use (&$conditions, $existing) {
                $key = $conditions['scope'] . '|' . $conditions['scope_id'] . '|' . $conditions['path'];
                return in_array($key, $existing, true) ? '1' : '0';
            }
        );
        $connection->method('insert')->willReturnCallback(function (string $table, array $row): int {
            $this->inserted[] = $row;
            return 1;
        });

        $setup = $this->createStub(ModuleDataSetupInterface::class);
        $setup->method('getConnection')->willReturn($connection);
        $setup->method('getTable')->willReturnArgument(0);

        (new MoveProMarketingConfig($setup))->apply();
    }
}
