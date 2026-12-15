<?php

declare(strict_types=1);

namespace Nebula\System\Test\Unit\Model\DataProvider;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Data\Collection;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Grid\Api\V1\CollectionRegistryInterface;
use Nebula\System\Model\DataProvider\BackupGridProvider;

/**
 * The Backups grid.
 *
 * Two row-level hazards are handled here and both fail silently rather than
 * loudly, which is why they are worth pinning. `date_object` is a `DateTime`
 * sitting in a grid row: casting one raises an `Error`, not an `Exception`, so
 * it takes out anything that stringifies a cell including CSV export. And
 * `time` is a unix integer that the Download and Rollback routes need verbatim,
 * so it must survive untouched.
 *
 * The date-range tests drive the real parent rather than stopping at this
 * class's own conversion, because what the collection finally receives is the
 * only thing that decides whether the filter is right. That is how the bug
 * recorded as OPEN-WAVES D25 was found, and these are the tests that now hold
 * the fix in place: the bounds must arrive as integers, and they must be the
 * day boundaries of the *store's* timezone, because that is the timezone the
 * column is displayed in.
 */
class BackupGridProviderTest extends TestCase
{
    /**
     * The resolved `time` column. It declares `filter: "date"`, which is what
     * used to divert the bounds into the generic date path and break them.
     */
    private const CONFIG = [
        'collection' => 'backup.collection',
        'columns' => [
            'time' => ['label' => 'Time', 'type' => 'date', 'filter' => 'date'],
            'display_name' => ['label' => 'Name', 'type' => 'text', 'filter' => 'text'],
        ],
    ];

    /** @var list<array{string, mixed}> every addFieldToFilter the collection saw */
    private array $applied = [];

    /** The store's timezone, which is what the day boundaries are computed in. */
    private string $configTimezone = 'UTC';

    /** @param list<array<string, mixed>> $rows */
    private function provider(array $rows = []): BackupGridProvider
    {
        $this->applied = [];
        $applied = &$this->applied;

        $collection = new class ($rows, $applied) extends Collection {
            /**
             * @param list<array<string, mixed>> $rows
             * @param list<array{string, mixed}> $applied
             */
            public function __construct(private array $rows, private array &$applied)
            {
            }

            public function addFieldToFilter($field, $condition = null)
            {
                $this->applied[] = [(string) $field, $condition];

                return $this;
            }

            /** @return list<\Magento\Framework\DataObject> */
            public function getItems()
            {
                return array_map(
                    static fn (array $row): \Magento\Framework\DataObject
                        => new \Magento\Framework\DataObject($row),
                    $this->rows
                );
            }

            public function getSize()
            {
                return count($this->rows);
            }

            public function setOrder($field, $direction = self::SORT_ORDER_DESC)
            {
                return $this;
            }

            public function setPageSize($size)
            {
                return $this;
            }

            public function setCurPage($page)
            {
                return $this;
            }
        };

        $registry = $this->createStub(CollectionRegistryInterface::class);
        $registry->method('resolve')->willReturn('Backup\Collection');

        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('create')->willReturn($collection);

        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('getConfigTimezone')->willReturn($this->configTimezone);

        return new BackupGridProvider(
            $objectManager,
            $this->createStub(LoggerInterface::class),
            $registry,
            $this->createStub(RequestInterface::class),
            $timezone
        );
    }

    /**
     * A `DateTime` in a grid row raises an `Error` on cast, so it must never
     * reach the renderer.
     */
    public function testTheDateTimeObjectIsStrippedFromEveryRow(): void
    {
        $data = $this->provider([
            ['time' => 1785283200, 'display_name' => 'a.sql', 'date_object' => new \DateTime()],
            ['time' => 1785283300, 'display_name' => 'b.sql', 'date_object' => new \DateTime()],
        ])->getData(self::CONFIG);

        $this->assertArrayNotHasKey('date_object', $data['items'][0]);
        $this->assertArrayNotHasKey('date_object', $data['items'][1]);
    }

    /** Download and Rollback build their routes from the raw value. */
    public function testTheRawTimestampSurvivesUntouched(): void
    {
        $data = $this->provider([['time' => 1785283200, 'display_name' => 'a.sql']])->getData(self::CONFIG);

        $this->assertSame(1785283200, $data['items'][0]['time']);
        $this->assertSame('a.sql', $data['items'][0]['display_name']);
        $this->assertSame(1, $data['totalCount']);
    }

    public function testRowsWithoutADateObjectPassThroughUnchanged(): void
    {
        $data = $this->provider([['time' => 1785283200, 'type' => 'db']])->getData(self::CONFIG);

        $this->assertSame(['time' => 1785283200, 'type' => 'db'], $data['items'][0]);
    }

    public function testAnEmptyGridIsNotAnError(): void
    {
        $this->assertSame(['items' => [], 'totalCount' => 0], $this->provider()->getData(self::CONFIG));
    }

    /**
     * A date the admin cannot type but a crafted query string can send. Dropping
     * it makes the grid ignore the filter; passing it through would compare
     * every row against nonsense and show an empty list with no explanation.
     */
    public function testAnUnparseableDateIsDroppedRatherThanCompared(): void
    {
        $this->provider()->getData(self::CONFIG, ['filters' => ['time_from' => 'not-a-date']]);

        $this->assertSame([], $this->applied, 'no filter should reach the collection');
    }

    public function testABlankDateIsIgnored(): void
    {
        $this->provider()->getData(self::CONFIG, ['filters' => ['time_from' => '', 'time_to' => '']]);

        $this->assertSame([], $this->applied);
    }

    /**
     * An array can only arrive from a hand-built query string. It is dropped
     * rather than passed on: leaving it in the params would send it down the
     * generic date path, which casts it away and filters on today instead.
     */
    public function testAnArrayFilterIsDroppedRatherThanGuessedAt(): void
    {
        $this->provider()->getData(self::CONFIG, ['filters' => ['time_from' => ['array']]]);

        $this->assertSame([], $this->applied);
    }

    /**
     * The fix for D25. The bound must reach the collection as an integer,
     * because `Data\\Collection\\Filesystem` compares it against the row's
     * integer `time` with `<`. Anything else is a string comparison that sorts
     * right only by accident.
     */
    public function testTheLowerBoundReachesTheCollectionAsAnInteger(): void
    {
        $this->provider()->getData(self::CONFIG, ['filters' => ['time_from' => '2026-07-29']]);

        $expected = (new \DateTimeImmutable('2026-07-29 00:00:00', new \DateTimeZone('UTC')))->getTimestamp();
        $this->assertSame([['time', ['from' => $expected]]], $this->applied);
        $this->assertIsInt($this->applied[0][1]['from']);
    }

    /**
     * The other half of D25. The admin types a date meaning a day in the
     * store's timezone and the column is displayed in it, so the bounds have to
     * be computed there. Using PHP's default timezone instead shifted every
     * bound by the offset: measured on this install (store America/Los_Angeles,
     * PHP UTC) a filter for 28 July returned the backup shown as 27 July.
     */
    public function testTheBoundsAreTheStoresDayNotThePhpDefaults(): void
    {
        $this->configTimezone = 'America/Los_Angeles';

        $this->provider()->getData(
            self::CONFIG,
            ['filters' => ['time_from' => '2026-07-28', 'time_to' => '2026-07-28']]
        );

        $la = new \DateTimeZone('America/Los_Angeles');
        $this->assertSame(
            [[
                'time',
                [
                    'from' => (new \DateTimeImmutable('2026-07-28 00:00:00', $la))->getTimestamp(),
                    'to' => (new \DateTimeImmutable('2026-07-28 23:59:59', $la))->getTimestamp(),
                ],
            ]],
            $this->applied
        );

        // The bound a UTC reading would have produced, which is the wrong one.
        $this->assertNotSame(
            (new \DateTimeImmutable('2026-07-28 00:00:00', new \DateTimeZone('UTC')))->getTimestamp(),
            $this->applied[0][1]['from']
        );
    }

    /** The upper bound is end-of-day, so a backup taken at 18:00 is included. */
    public function testTheUpperBoundCoversTheWholeDay(): void
    {
        $this->provider()->getData(self::CONFIG, ['filters' => ['time_to' => '2026-07-29']]);

        $utc = new \DateTimeZone('UTC');
        $this->assertSame(
            [['time', ['to' => (new \DateTimeImmutable('2026-07-29 23:59:59', $utc))->getTimestamp()]]],
            $this->applied
        );
        $this->assertGreaterThan(
            (new \DateTimeImmutable('2026-07-29 18:00:00', $utc))->getTimestamp(),
            $this->applied[0][1]['to']
        );
    }

    /**
     * Both boundary seconds belong to the day the admin asked for. The old code
     * excluded a backup landing exactly on the lower bound.
     */
    public function testABackupOnEitherBoundarySecondIsIncluded(): void
    {
        $this->provider()->getData(
            self::CONFIG,
            ['filters' => ['time_from' => '2026-07-30', 'time_to' => '2026-07-30']]
        );

        $utc = new \DateTimeZone('UTC');
        $range = $this->applied[0][1];

        $this->assertSame((new \DateTimeImmutable('2026-07-30 00:00:00', $utc))->getTimestamp(), $range['from']);
        $this->assertSame((new \DateTimeImmutable('2026-07-30 23:59:59', $utc))->getTimestamp(), $range['to']);
        $this->assertSame(86399, $range['to'] - $range['from'], 'the range spans the whole day');
    }

    public function testBothBoundsArriveAsOneRangeFilter(): void
    {
        $this->provider()->getData(
            self::CONFIG,
            ['filters' => ['time_from' => '2026-07-01', 'time_to' => '2026-07-31']]
        );

        $this->assertCount(1, $this->applied, 'a range is one filter, not two');
        $this->assertSame('time', $this->applied[0][0]);
        $this->assertArrayHasKey('from', $this->applied[0][1]);
        $this->assertArrayHasKey('to', $this->applied[0][1]);
    }
}
