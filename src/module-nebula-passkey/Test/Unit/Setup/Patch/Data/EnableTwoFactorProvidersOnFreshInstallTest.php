<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Setup\Patch\Data;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Nebula\Passkey\Setup\Patch\Data\EnableTwoFactorProvidersOnFreshInstall;
use PHPUnit\Framework\TestCase;

/**
 * Only an empty install with no saved value gets the providers; every other case is left alone.
 */
class EnableTwoFactorProvidersOnFreshInstallTest extends TestCase
{
    public function testSetsTheProvidersOnAnEmptyInstall(): void
    {
        $connection = $this->connection(admins: 0, saved: 0);
        $connection->expects($this->once())->method('insert')->with(
            'core_config_data',
            [
                'scope' => 'default',
                'scope_id' => 0,
                'path' => 'twofactorauth/general/force_providers',
                'value' => 'google,nebula_passkey',
            ]
        );

        $this->patch($connection)->apply();
    }

    public function testLeavesAStoreWithAdministratorsAlone(): void
    {
        $connection = $this->connection(admins: 2, saved: 0);
        $connection->expects($this->never())->method('insert');

        $this->patch($connection)->apply();
    }

    public function testNeverOverwritesASavedValueEvenAnEmptyOne(): void
    {
        $connection = $this->connection(admins: 0, saved: 1);
        $connection->expects($this->never())->method('insert');

        $this->patch($connection)->apply();
    }

    /**
     * @param int $admins
     * @param int $saved
     * @return \Magento\Framework\DB\Adapter\AdapterInterface&\PHPUnit\Framework\MockObject\MockObject
     */
    private function connection(int $admins, int $saved): AdapterInterface
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturnOnConsecutiveCalls((string) $admins, (string) $saved);

        return $connection;
    }

    /**
     * @param \Magento\Framework\DB\Adapter\AdapterInterface $connection
     * @return \Nebula\Passkey\Setup\Patch\Data\EnableTwoFactorProvidersOnFreshInstall
     */
    private function patch(AdapterInterface $connection): EnableTwoFactorProvidersOnFreshInstall
    {
        $setup = $this->createMock(ModuleDataSetupInterface::class);
        $setup->method('getConnection')->willReturn($connection);
        $setup->method('getTable')->willReturnArgument(0);

        return new EnableTwoFactorProvidersOnFreshInstall($setup);
    }
}
