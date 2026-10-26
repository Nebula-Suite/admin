<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Test\Unit\Cron;

use Magento\Framework\FlagManager;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Cron\CleanWindowBoundaries;
use Nebula\ProductLabel\Model\Cache\LabelCacheCleaner;
use Nebula\ProductLabel\Model\ResourceModel\Label as LabelResource;
use Nebula\ProductLabel\Model\Storefront\ActiveLabels;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class CleanWindowBoundariesTest extends TestCase
{
    private FlagManager&MockObject $flags;

    private LabelResource&Stub $resource;

    private LabelCacheCleaner&MockObject $cleaner;

    private CleanWindowBoundaries $cron;

    protected function setUp(): void
    {
        $this->flags = $this->createMock(FlagManager::class);
        $this->resource = $this->createStub(LabelResource::class);
        $this->cleaner = $this->createMock(LabelCacheCleaner::class);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn([]);

        $this->cron = new CleanWindowBoundaries(
            $this->flags,
            $this->resource,
            $this->createStub(ActiveLabels::class),
            $this->cleaner,
            $storeManager,
            $this->createStub(TimezoneInterface::class)
        );
    }

    public function testTheFirstRunOnlyStartsTheClock(): void
    {
        $this->flags->method('getFlagData')->willReturn(null);
        $this->flags->expects(self::once())->method('saveFlag');
        $this->cleaner->expects(self::never())->method('clean');

        $this->cron->execute();
    }

    public function testABoundaryIsCleanedBeforeTheRunIsRemembered(): void
    {
        $this->flags->method('getFlagData')->willReturn('2026-11-27 08:00:00');
        $this->resource->method('findWindowBoundaries')->willReturn([
            ['label_id' => 1, 'source' => LabelInterface::SOURCE_NEW],
        ]);

        $calls = [];
        $this->cleaner->expects(self::once())->method('clean')->willReturnCallback(static function () use (&$calls): void {
            $calls[] = 'clean';
        });
        $this->flags->expects(self::once())->method('saveFlag')->willReturnCallback(static function () use (&$calls): bool {
            $calls[] = 'flag';

            return true;
        });

        $this->cron->execute();

        self::assertSame(['clean', 'flag'], $calls);
    }

    public function testAFailedCleanLeavesTheBoundaryForTheNextRun(): void
    {
        $this->flags->method('getFlagData')->willReturn('2026-11-27 08:00:00');
        $this->resource->method('findWindowBoundaries')->willReturn([
            ['label_id' => 1, 'source' => LabelInterface::SOURCE_NEW],
        ]);
        $this->cleaner->expects(self::once())->method('clean')->willThrowException(new \RuntimeException('cache down'));
        $this->flags->expects(self::never())->method('saveFlag');

        $this->expectException(\RuntimeException::class);

        $this->cron->execute();
    }
}
