<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Setup\Patch\Data;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Nebula\Core\Setup\Patch\Data\MigrateTabbedEditLayoutsConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class MigrateTabbedEditLayoutsConfigTest extends TestCase
{
    private const NEW_PATH = 'nebula/theme/use_tabbed_edit_layouts';

    private MockObject $connection;

    private MigrateTabbedEditLayoutsConfig $patch;

    protected function setUp(): void
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();

        $this->connection = $this->createMock(AdapterInterface::class);
        $this->connection->method('select')->willReturn($select);

        $setup = $this->createMock(ModuleDataSetupInterface::class);
        $setup->method('getConnection')->willReturn($this->connection);
        $setup->method('getTable')->willReturnArgument(0);
        $setup->expects($this->once())->method('startSetup');
        $setup->expects($this->once())->method('endSetup');

        $this->patch = new MigrateTabbedEditLayoutsConfig($setup);
    }

    /**
     * @param array<int, array<string, string>> $rows
     */
    private function givenRows(array $rows): void
    {
        $this->connection->method('fetchAll')->willReturn($rows);
    }

    private function row(string $path, string $value, string $scope = 'default', string $scopeId = '0'): array
    {
        return ['scope' => $scope, 'scope_id' => $scopeId, 'path' => $path, 'value' => $value];
    }

    public function testEnablesDefaultScopeWhenAnyOldToggleWasOn(): void
    {
        $this->givenRows([
            $this->row('nebula/theme/enable_product_edit_tabs', '0'),
            $this->row('nebula/theme/enable_cms_block_edit_tabs', '1'),
        ]);

        $this->connection->expects($this->once())->method('insert')->with(
            'core_config_data',
            ['scope' => 'default', 'scope_id' => 0, 'path' => self::NEW_PATH, 'value' => '1']
        );

        $this->patch->apply();
    }

    public function testWritesOneRowPerScopeEvenWhenSeveralToggleInIt(): void
    {
        $this->givenRows([
            $this->row('nebula/theme/enable_product_edit_tabs', '1'),
            $this->row('nebula/theme/enable_cms_page_edit_tabs', '1'),
            $this->row('nebula/theme/enable_product_edit_tabs', '1', 'stores', '2'),
        ]);

        $inserted = [];
        $this->connection->expects($this->exactly(2))->method('insert')->willReturnCallback(
            function (string $table, array $data) use (&$inserted): int {
                $inserted[] = $data['scope'] . '/' . $data['scope_id'];
                return 1;
            }
        );

        $this->patch->apply();

        $this->assertSame(['default/0', 'stores/2'], $inserted);
    }

    public function testWritesNothingWhenNoOldToggleWasOn(): void
    {
        $this->givenRows([
            $this->row('nebula/theme/enable_product_edit_tabs', '0'),
            $this->row('nebula/theme/enable_landing_page_edit_tabs', '0', 'websites', '1'),
        ]);

        $this->connection->expects($this->never())->method('insert');

        $this->patch->apply();
    }

    public function testKeepsAnExistingValueForTheNewPath(): void
    {
        $this->givenRows([
            $this->row('nebula/theme/enable_product_edit_tabs', '1'),
            $this->row(self::NEW_PATH, '0'),
        ]);

        $this->connection->expects($this->never())->method('insert');

        $this->patch->apply();
    }

    public function testWritesNothingOnAShopWithoutConfigRows(): void
    {
        $this->givenRows([]);

        $this->connection->expects($this->never())->method('insert');

        $this->patch->apply();
    }
}
