<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\App\State;
use Nebula\Core\Model\Edition;
use Nebula\Theme\ViewModel\ShopInfo;
use PHPUnit\Framework\TestCase;

/**
 * The Sessions row in the ShopInfo popover.
 *
 * Files sessions hold an exclusive lock for the whole request and live on one server's disk, so in
 * production they are flagged. On a production shop two requests a page fires together queued
 * behind each other: the customer-price request went from about 500 ms alone to 922 to 1114 ms.
 * In developer mode files are normal and nothing warns.
 */
class ShopInfoSessionStorageTest extends TestCase
{
    /**
     * @param array<string, mixed> $config
     */
    private function shopInfo(string $mode, array $config): ShopInfo
    {
        $state = $this->createStub(State::class);
        $state->method('getMode')->willReturn($mode);
        $deploymentConfig = $this->createStub(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturnCallback(
            static fn (string $path) => $config[$path] ?? null
        );

        return new ShopInfo($this->createStub(ProductMetadataInterface::class), $state, $deploymentConfig, new Edition());
    }

    public function testFilesInProductionWarns(): void
    {
        $shopInfo = $this->shopInfo(State::MODE_PRODUCTION, ['session/save' => 'files']);

        self::assertTrue($shopInfo->isSessionStorageWarning());
        self::assertSame('nebula-chip--warning', $shopInfo->getSessionChipModifier());
        self::assertSame('Files', $shopInfo->getSessionStorageLabel());
    }

    public function testNoSessionBlockIsMagentosDefaultFiles(): void
    {
        $shopInfo = $this->shopInfo(State::MODE_PRODUCTION, []);

        self::assertSame('files', $shopInfo->getSessionStorage());
        self::assertTrue($shopInfo->isSessionStorageWarning());
    }

    public function testFilesInDeveloperModeIsNeutral(): void
    {
        $shopInfo = $this->shopInfo(State::MODE_DEVELOPER, ['session/save' => 'files']);

        self::assertFalse($shopInfo->isSessionStorageWarning());
        self::assertSame('nebula-chip--muted', $shopInfo->getSessionChipModifier());
    }

    public function testRedisSaysWhetherItLocks(): void
    {
        self::assertSame('Redis, locking', $this->shopInfo(State::MODE_PRODUCTION, ['session/save' => 'redis'])
            ->getSessionStorageLabel());
        self::assertSame('Redis', $this->shopInfo(State::MODE_PRODUCTION, [
            'session/save' => 'redis',
            'session/redis/disable_locking' => '1',
        ])->getSessionStorageLabel());
        self::assertFalse($this->shopInfo(State::MODE_PRODUCTION, ['session/save' => 'redis'])
            ->isSessionStorageWarning());
    }

    public function testAnUnknownHandlerShowsItsName(): void
    {
        self::assertSame('memcached', $this->shopInfo(State::MODE_PRODUCTION, ['session/save' => 'memcached'])
            ->getSessionStorageLabel());
    }
}
