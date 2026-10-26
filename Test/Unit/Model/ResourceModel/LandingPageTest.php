<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Select;
use Magento\Framework\Model\ResourceModel\Db\Context;
use Nebula\LandingPage\Model\ResourceModel\LandingPage;
use PHPUnit\Framework\TestCase;

class LandingPageTest extends TestCase
{
    public function testPerViewKeyRowCountsOnlyForAPageAssignedToTheStoreView(): void
    {
        $calls = $this->selectCallsOfFindOtherPageUsingKey();

        $this->assertSame(['nebula_landing_page_url_key', 'nebula_landing_page_store'], $calls[0]['tables']);
        $this->assertContains(['assigned.store_id IN (?)', [0, 2]], $calls[0]['where']);
    }

    /**
     * @return array<int, array{tables: string[], where: array<int, array>}> one entry per select built
     */
    private function selectCallsOfFindOtherPageUsingKey(): array
    {
        $calls = [];
        $connection = $this->createMock(Mysql::class);
        $connection->method('select')->willReturnCallback(function () use (&$calls) {
            $index = count($calls);
            $calls[$index] = ['tables' => [], 'where' => []];
            $select = $this->createMock(Select::class);
            $record = function (string $method) use (&$calls, $index, $select) {
                return function (...$args) use (&$calls, $index, $select, $method) {
                    if ($method === 'where') {
                        $calls[$index]['where'][] = array_slice($args, 0, 2);
                    } else {
                        $table = is_array($args[0]) ? reset($args[0]) : $args[0];
                        $calls[$index]['tables'][] = $table;
                    }

                    return $select;
                };
            };
            foreach (['from', 'join', 'joinLeft', 'where', 'order', 'limit', 'union'] as $method) {
                $select->method($method)->willReturnCallback($record($method));
            }

            return $select;
        });
        $connection->method('quoteInto')->willReturnArgument(0);

        $resources = $this->createMock(ResourceConnection::class);
        $resources->method('getConnection')->willReturn($connection);
        $resources->method('getTableName')->willReturnArgument(0);
        $context = $this->createMock(Context::class);
        $context->method('getResources')->willReturn($resources);

        (new LandingPage($context))->findOtherPageUsingKey('sale', 2, 9);

        return $calls;
    }
}
