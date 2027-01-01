<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Cron;

use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\FlagManager;
use Magento\Framework\Indexer\CacheContext;
use Magento\Framework\Indexer\CacheContextFactory;
use Nebula\LandingPage\Cron\CleanWindowBoundaries;
use Nebula\LandingPage\Model\ResourceModel\LandingPage as LandingPageResource;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class CleanWindowBoundariesTest extends TestCase
{
    private FlagManager&MockObject $flags;

    private LandingPageResource&MockObject $resource;

    private ManagerInterface&MockObject $events;

    private CacheContextFactory&Stub $contexts;

    protected function setUp(): void
    {
        $this->flags = $this->createMock(FlagManager::class);
        $this->resource = $this->createMock(LandingPageResource::class);
        $this->events = $this->createMock(ManagerInterface::class);
        $this->contexts = $this->createStub(CacheContextFactory::class);
        $this->contexts->method('create')->willReturnCallback(static fn (): CacheContext => new CacheContext());
    }

    private function execute(): void
    {
        (new CleanWindowBoundaries($this->flags, $this->resource, $this->contexts, $this->events))->execute();
    }

    public function testTheTagsOfEveryAffectedPageAreCleanedThroughTheEvent(): void
    {
        $this->resource->method('findPagesAffectedByWindow')->willReturn([3, 7]);

        $tags = [];
        $this->events->expects(self::once())->method('dispatch')->willReturnCallback(
            static function (string $event, array $data) use (&$tags): void {
                $tags[$event] = $data['object']->getIdentities();
            }
        );

        $this->execute();

        self::assertSame(['clean_cache_by_tags' => ['nebula_lp_3', 'nebula_lp_7']], $tags);
    }

    public function testNothingIsCleanedWhenNoBoundaryPassed(): void
    {
        $this->resource->method('findPagesAffectedByWindow')->willReturn([]);
        $this->events->expects(self::never())->method('dispatch');
        $this->flags->expects(self::once())->method('saveFlag');

        $this->execute();
    }

    public function testALateRunLooksBackToTheLastRunAndOverlapsIt(): void
    {
        $this->flags->method('getFlagData')->willReturn('2026-11-27 08:00:00');
        $this->resource->expects(self::once())->method('findPagesAffectedByWindow')
            ->with('2026-11-27 07:59:00', self::anything())
            ->willReturn([]);

        $this->execute();
    }

    public function testTheFirstRunLooksAtEveryBoundaryThatPassed(): void
    {
        $this->flags->method('getFlagData')->willReturn(null);
        $this->resource->expects(self::once())->method('findPagesAffectedByWindow')
            ->with('1970-01-01 00:00:01', self::anything())
            ->willReturn([]);

        $this->execute();
    }

    public function testTheIntervalAndTheRememberedRunAreUtcWhateverThePhpTimezone(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Pacific/Kiritimati');

        try {
            $until = null;
            $this->resource->method('findPagesAffectedByWindow')->willReturnCallback(
                static function (string $since, string $to) use (&$until): array {
                    $until = $to;

                    return [];
                }
            );
            $saved = null;
            $this->flags->method('saveFlag')->willReturnCallback(
                static function (string $code, mixed $value) use (&$saved): bool {
                    $saved = $value;

                    return true;
                }
            );

            $this->execute();

            self::assertSame($until, $saved);
            self::assertEqualsWithDelta(time(), strtotime($until . ' UTC'), 5);
        } finally {
            date_default_timezone_set($zone);
        }
    }

    public function testAFailedCleanLeavesTheBoundaryForTheNextRun(): void
    {
        $this->resource->method('findPagesAffectedByWindow')->willReturn([3]);
        $this->events->method('dispatch')->willThrowException(new \RuntimeException('cache down'));
        $this->flags->expects(self::never())->method('saveFlag');

        $this->expectException(\RuntimeException::class);

        $this->execute();
    }
}
