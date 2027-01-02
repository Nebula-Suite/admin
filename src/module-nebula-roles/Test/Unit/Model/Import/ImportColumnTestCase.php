<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Model\Import;

use Magento\Catalog\Helper\Data as CatalogData;
use Magento\CatalogImportExport\Model\Import\Product as ImportProduct;
use Magento\CatalogImportExport\Model\Import\Product\Option;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\EntityManager\EntityMetadataInterface;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * Stored rows by table, and an import whose cells core itself takes apart.
 */
abstract class ImportColumnTestCase extends TestCase
{
    /** @var array<string, array<int|string, mixed>> what a select from the table gives */
    protected array $tables = [];

    /** @var \WeakMap<Select, array{table: string, where: array<string, mixed>}> */
    private \WeakMap $selects;

    protected function database(): ResourceConnection
    {
        $this->selects = new \WeakMap();
        $rows = fn (Select $select): array => $this->tables[$this->selects[$select]['table']] ?? [];

        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturnCallback($this->select(...));
        $connection->method('fetchAll')->willReturnCallback($rows);
        $connection->method('fetchPairs')->willReturnCallback($rows);
        $connection->method('fetchRow')->willReturnCallback(
            static fn (Select $select): array|false => $rows($select)[0] ?? false
        );
        $connection->method('fetchOne')->willReturnCallback(function (Select $select) use ($rows): mixed {
            foreach ($rows($select) as $row) {
                if (array_intersect_key($this->selects[$select]['where'], $row) == array_diff_key($row, ['value' => 0])) {
                    return $row['value'];
                }
            }

            return false;
        });

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return $resource;
    }

    protected function metadataPool(): MetadataPool
    {
        $metadata = $this->createStub(EntityMetadataInterface::class);
        $metadata->method('getLinkField')->willReturn('entity_id');
        $pool = $this->createStub(MetadataPool::class);
        $pool->method('getMetadata')->willReturn($metadata);

        return $pool;
    }

    protected function catalogData(bool $isPriceGlobal = true): CatalogData
    {
        $data = $this->createStub(CatalogData::class);
        $data->method('isPriceGlobal')->willReturn($isPriceGlobal);

        return $data;
    }

    /**
     * Store view "default" and website "base" exist, both with id 1.
     */
    protected function storeManager(): StoreManagerInterface
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $website = $this->createStub(WebsiteInterface::class);
        $website->method('getId')->willReturn(1);

        $manager = $this->createStub(StoreManagerInterface::class);
        $manager->method('getStore')->willReturn($store);
        $manager->method('getWebsite')->willReturnCallback(
            static fn (string $code) => $code === 'base' ? $website : throw new NoSuchEntityException()
        );

        return $manager;
    }

    protected function import(string $separator = ','): ImportProduct
    {
        $import = $this->createStub(ImportProduct::class);
        $import->method('getMultipleValueSeparator')->willReturn($separator);
        $import->method('getEmptyAttributeValueConstant')->willReturn('__EMPTY__VALUE__');

        $options = $this->getStubBuilder(Option::class)->disableOriginalConstructor()->onlyMethods([])->getStub();
        (new \ReflectionProperty(Option::class, '_productEntity'))->setValue($options, $import);
        $import->method('getOptionEntity')->willReturn($options);

        return $import;
    }

    private function select(): Select
    {
        $select = $this->createStub(Select::class);
        $this->selects[$select] = ['table' => '', 'where' => []];

        $select->method('from')->willReturnCallback(function (array|string $table) use ($select): Select {
            $this->selects[$select]['table'] = is_array($table) ? current($table) : $table;

            return $select;
        });
        $select->method('where')->willReturnCallback(function (string $condition, mixed $value = null) use ($select): Select {
            $this->selects[$select]['where'][explode(' ', $condition)[0]] = $value;

            return $select;
        });
        foreach (['join', 'joinLeft', 'limit'] as $method) {
            $select->method($method)->willReturnSelf();
        }

        return $select;
    }
}
