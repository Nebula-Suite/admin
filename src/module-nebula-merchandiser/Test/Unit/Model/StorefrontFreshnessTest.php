<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Indexer\IndexerInterface;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Indexer\StateInterface;
use Magento\Framework\Mview\View\ChangelogInterface;
use Magento\Framework\Mview\View\StateInterface as ViewStateInterface;
use Magento\Framework\Mview\ViewInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Merchandiser\Model\Index\StorefrontFreshness;

/**
 * The save works and the shopper sees nothing: eight products reordered on
 * 2026-09-04, written correctly, and the listing unchanged for five hours
 * because the instance had no cron. What is asserted here is that the three
 * situations stay distinguishable — including the one where everything is fine,
 * which has to stay silent or the other two stop being read.
 */
class StorefrontFreshnessTest extends TestCase
{
    private const NOW = 1_757_000_000;

    /** @var array<string, array{scheduled: bool, backlog: int, status: string}> */
    private array $indexers = [];

    private ?int $lastCronRun = null;

    public function testAnIndexWithNothingQueuedSaysNothing(): void
    {
        $this->indexer('catalog_category_product', scheduled: true, backlog: 0);
        $this->indexer('catalog_product_category', scheduled: true, backlog: 0);

        $report = $this->freshness()->report();

        self::assertSame(StorefrontFreshness::STATE_CURRENT, $report['state']);
        self::assertSame('', $report['message'], 'a save on a healthy install is not an announcement');
    }

    public function testAQueuedSaveWithCronAlivePromisesTheNextRun(): void
    {
        $this->indexer('catalog_category_product', scheduled: true, backlog: 8);
        $this->indexer('catalog_product_category', scheduled: true, backlog: 0);
        $this->cronRanSecondsAgo(45);

        $report = $this->freshness()->report();

        self::assertSame(StorefrontFreshness::STATE_PENDING, $report['state']);
        self::assertStringContainsString('next runs', $report['message']);
        self::assertSame(['catalog_category_product'], $report['indexers']);
    }

    /**
     * The measured case. The backlog is real, and so is the fact that nothing
     * is going to consume it.
     */
    public function testAQueuedSaveWithASilentCronSaysSoAndSaysHowLong(): void
    {
        $this->indexer('catalog_category_product', scheduled: true, backlog: 0);
        $this->indexer('catalog_product_category', scheduled: true, backlog: 8);
        $this->cronRanSecondsAgo(5 * 3600);

        $report = $this->freshness()->report();

        self::assertSame(StorefrontFreshness::STATE_STALLED, $report['state']);
        self::assertStringContainsString('5 hours', $report['message']);
        self::assertSame(['catalog_product_category'], $report['indexers']);
    }

    /** An empty cron history is the loudest answer, not an unknown one. */
    public function testCronThatHasNeverRunIsNamedRatherThanGuessedAt(): void
    {
        $this->indexer('catalog_category_product', scheduled: true, backlog: 3);
        $this->indexer('catalog_product_category', scheduled: true, backlog: 0);
        $this->lastCronRun = null;

        $report = $this->freshness()->report();

        self::assertSame(StorefrontFreshness::STATE_STALLED, $report['state']);
        self::assertStringContainsString('never run', $report['message']);
    }

    /**
     * A scheduled indexer stays VALID while its changelog grows, so status
     * alone reports a queue of ten thousand rows as a healthy index.
     */
    public function testAScheduledIndexerIsJudgedByItsBacklogNotItsStatus(): void
    {
        $this->indexer('catalog_category_product', scheduled: true, backlog: 12, status: StateInterface::STATUS_VALID);
        $this->indexer('catalog_product_category', scheduled: true, backlog: 0);
        $this->cronRanSecondsAgo(30);

        self::assertSame(StorefrontFreshness::STATE_PENDING, $this->freshness()->report()['state']);
    }

    /** A realtime indexer has no changelog to read, so its status is the answer. */
    public function testARealtimeIndexerIsJudgedByItsStatus(): void
    {
        $this->indexer('catalog_category_product', scheduled: false, backlog: 0, status: StateInterface::STATUS_INVALID);
        $this->indexer('catalog_product_category', scheduled: false, backlog: 0, status: StateInterface::STATUS_VALID);
        $this->cronRanSecondsAgo(30);

        $report = $this->freshness()->report();

        self::assertSame(StorefrontFreshness::STATE_PENDING, $report['state']);
        self::assertSame(['catalog_category_product'], $report['indexers']);
    }

    /**
     * The save already committed. Whatever this class cannot read, it does not
     * get to turn into a failed save or a false alarm.
     */
    public function testAnUnreadableIndexerIsLoggedAndReportedAsNothingToSay(): void
    {
        $logged = [];
        $registry = $this->createStub(IndexerRegistry::class);
        $registry->method('get')->willThrowException(new \RuntimeException('no such indexer'));

        $report = $this->freshness($registry, $logged)->report();

        self::assertSame(StorefrontFreshness::STATE_CURRENT, $report['state']);
        self::assertCount(1, $logged);
    }

    /** The endpoint reads an epoch straight from the database, never a string. */
    private function cronRanSecondsAgo(int $seconds): void
    {
        $this->lastCronRun = self::NOW - $seconds;
    }

    private function indexer(
        string $id,
        bool $scheduled,
        int $backlog,
        string $status = StateInterface::STATUS_VALID
    ): void {
        $this->indexers[$id] = ['scheduled' => $scheduled, 'backlog' => $backlog, 'status' => $status];
    }

    /**
     * @param list<string> $logged
     */
    private function freshness(?IndexerRegistry $registry = null, array &$logged = []): StorefrontFreshness
    {
        $registry ??= $this->registry();

        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();

        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturnCallback(
            fn () => $this->lastCronRun === null ? false : (string) $this->lastCronRun
        );

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $dateTime = $this->createStub(DateTime::class);
        $dateTime->method('gmtTimestamp')->willReturn(self::NOW);

        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('warning')->willReturnCallback(
            static function (string $message) use (&$logged): void {
                $logged[] = $message;
            }
        );

        return new StorefrontFreshness($registry, $resource, $dateTime, $logger);
    }

    private function registry(): IndexerRegistry
    {
        $registry = $this->createStub(IndexerRegistry::class);
        $registry->method('get')->willReturnCallback(
            function (string $id): IndexerInterface {
                $spec = $this->indexers[$id];

                $changelog = $this->createStub(ChangelogInterface::class);
                $changelog->method('getVersion')->willReturn(100 + $spec['backlog']);

                $viewState = $this->createStub(ViewStateInterface::class);
                $viewState->method('getVersionId')->willReturn(100);

                $view = $this->createStub(ViewInterface::class);
                $view->method('getChangelog')->willReturn($changelog);
                $view->method('getState')->willReturn($viewState);

                $indexer = $this->createStub(IndexerInterface::class);
                $indexer->method('isScheduled')->willReturn($spec['scheduled']);
                $indexer->method('getStatus')->willReturn($spec['status']);
                $indexer->method('getView')->willReturn($view);

                return $indexer;
            }
        );

        return $registry;
    }
}
