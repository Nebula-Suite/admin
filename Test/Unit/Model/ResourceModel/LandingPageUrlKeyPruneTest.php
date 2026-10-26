<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Select;
use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\ResourceModel\Db\Context;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\ResourceModel\LandingPage;
use PHPUnit\Framework\TestCase;

class LandingPageUrlKeyPruneTest extends TestCase
{
    public function testUnassigningAStoreViewDeletesItsUrlKey(): void
    {
        $deletes = $this->save(storeIds: [1, 2], storeUrlKeys: null);

        $this->assertContains(
            ['nebula_landing_page_url_key', ['page_id = ?' => 9, 'store_id NOT IN (?)' => [1, 2]]],
            $deletes
        );
    }

    public function testUnassigningEveryStoreViewDeletesAllUrlKeys(): void
    {
        $deletes = $this->save(storeIds: [], storeUrlKeys: null);

        $this->assertContains(['nebula_landing_page_url_key', ['page_id = ?' => 9]], $deletes);
    }

    public function testAssignmentToAllViewsKeepsPerViewUrlKeys(): void
    {
        $deletes = $this->save(storeIds: [0], storeUrlKeys: null);

        $this->assertSame([['nebula_landing_page_store', ['page_id = ?' => 9]]], $deletes);
    }

    public function testSavedUrlKeysSkipUnassignedStoreViews(): void
    {
        $inserted = [];
        $this->save(storeIds: null, storeUrlKeys: [1 => 'sale', 3 => 'old'], assigned: [1, 2], inserted: $inserted);

        $this->assertSame([['page_id' => 9, 'store_id' => 1, 'url_key' => 'sale']], $inserted);
    }

    /**
     * @param int[]|null $storeIds
     * @param array<int, string>|null $storeUrlKeys
     * @param int[] $assigned what the store table answers when the object carries no store ids
     * @param array $inserted receives the rows written to the url key table
     * @return array<int, array{0: string, 1: array}> every delete as table and where
     */
    private function save(
        ?array $storeIds,
        ?array $storeUrlKeys,
        array $assigned = [],
        array &$inserted = []
    ): array {
        $deletes = [];
        $connection = $this->createMock(Mysql::class);
        $connection->method('select')->willReturnCallback(function () {
            $select = $this->createMock(Select::class);
            foreach (['from', 'where'] as $method) {
                $select->method($method)->willReturnSelf();
            }

            return $select;
        });
        $connection->method('fetchCol')->willReturn($assigned);
        $connection->method('delete')->willReturnCallback(function (string $table, array $where) use (&$deletes) {
            $deletes[] = [$table, $where];

            return 0;
        });
        $connection->method('insertMultiple')->willReturnCallback(
            function (string $table, array $rows) use (&$inserted) {
                if ($table === 'nebula_landing_page_url_key') {
                    $inserted = $rows;
                }

                return count($rows);
            }
        );

        $resources = $this->createMock(ResourceConnection::class);
        $resources->method('getConnection')->willReturn($connection);
        $resources->method('getTableName')->willReturnArgument(0);
        $context = $this->createMock(Context::class);
        $context->method('getResources')->willReturn($resources);

        $data = array_filter(
            [LandingPageInterface::STORE_IDS => $storeIds, LandingPageInterface::STORE_URL_KEYS => $storeUrlKeys],
            fn ($value) => $value !== null
        );
        $object = new class ($data) extends AbstractModel {
            public function __construct(array $data)
            {
                $this->_data = $data;
                $this->setId(9);
            }

            public function getStoreIds(): ?array
            {
                return $this->_data['store_ids'];
            }

            public function storeUrlKeyMap(): array
            {
                return $this->_data['store_url_keys'] ?? [];
            }
        };

        $resource = new LandingPage($context);
        $method = new \ReflectionMethod($resource, '_afterSave');
        $method->invoke($resource, $object);

        return $deletes;
    }
}
