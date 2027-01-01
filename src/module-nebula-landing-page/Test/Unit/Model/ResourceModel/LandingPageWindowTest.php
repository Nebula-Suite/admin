<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Select;
use Magento\Framework\Model\ResourceModel\Db\Context;
use Nebula\LandingPage\Model\ResourceModel\LandingPage;
use PHPUnit\Framework\TestCase;

class LandingPageWindowTest extends TestCase
{
    /**
     * @param array<int, string[]> $results one result per query, in order
     */
    private function resource(array $results): LandingPage
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();

        $connection = $this->createMock(Mysql::class);
        $connection->method('select')->willReturn($select);
        $connection->expects(self::exactly(count($results)))->method('fetchCol')
            ->willReturnOnConsecutiveCalls(...$results);

        $resources = $this->createStub(ResourceConnection::class);
        $resources->method('getConnection')->willReturn($connection);
        $resources->method('getTableName')->willReturnArgument(0);
        $context = $this->createStub(Context::class);
        $context->method('getResources')->willReturn($resources);

        return new LandingPage($context);
    }

    public function testTheHubsAndTheListedPagesComeWithThePageOnce(): void
    {
        $pageIds = $this->resource([['5'], ['2', '9'], ['9', '5']])
            ->findPagesAffectedByWindow('2026-11-27 08:00:00', '2026-11-27 08:05:00');

        self::assertSame([5, 2, 9], $pageIds);
    }

    public function testNoBoundaryMeansNoHubLookup(): void
    {
        $pageIds = $this->resource([[]])
            ->findPagesAffectedByWindow('2026-11-27 08:00:00', '2026-11-27 08:05:00');

        self::assertSame([], $pageIds);
    }
}
