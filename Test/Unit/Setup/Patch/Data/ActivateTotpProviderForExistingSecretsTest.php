<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Setup\Patch\Data;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Nebula\Passkey\Model\TwoFactor\AdminTotpFactor;
use Nebula\Passkey\Setup\Patch\Data\ActivateTotpProviderForExistingSecrets;
use PHPUnit\Framework\TestCase;

/**
 * Administrators with a confirmed secret get the provider; nobody else is touched.
 */
class ActivateTotpProviderForExistingSecretsTest extends TestCase
{
    public function testActivatesEveryConfirmedAdmin(): void
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->expects($this->once())->method('where')->with('confirmed_at IS NOT NULL')->willReturnSelf();

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchCol')->willReturn(['3', '8']);

        $setup = $this->createMock(ModuleDataSetupInterface::class);
        $setup->method('getConnection')->willReturn($connection);
        $setup->method('getTable')->willReturnArgument(0);

        $factor = $this->createMock(AdminTotpFactor::class);
        $factor->expects($this->exactly(2))->method('confirmed')->with(
            $this->callback(static fn (int $id): bool => in_array($id, [3, 8], true))
        );

        (new ActivateTotpProviderForExistingSecrets($setup, $factor))->apply();
    }
}
