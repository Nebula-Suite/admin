<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Selection;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\DataObject;
use Magento\Framework\ObjectManagerInterface;
use Nebula\Component\Api\V1\SelectionSourceInterface;

/**
 * The shared half of the flat-table record sources: admin users, product attributes, customer
 * groups, URL rewrites and store views.
 *
 * Each is one table, an integer primary key and an edit route that takes that key, so a subclass
 * names the table's columns and builds the row's label and qualifier; searching, resolving and
 * linking are here. The row id is the primary key and resolve() takes the same key back, so a
 * palette pin or recent of any of these stores the value it is later resolved by.
 *
 * Every term must match one of the searched columns, and the terms are ANDed, as in every other
 * source.
 */
abstract class AbstractRecordSource implements SelectionSourceInterface
{
    public function __construct(
        private readonly ObjectManagerInterface $objectManager,
        private readonly UrlInterface $urlBuilder
    ) {
    }

    /**
     * @return class-string<AbstractDb>
     */
    abstract protected function getCollectionName(): string;

    /** Primary key column, qualified where the collection joins a second table. */
    abstract protected function getIdField(): string;

    /**
     * Columns a search term may match.
     *
     * @return array<int, string>
     */
    abstract protected function getSearchFields(): array;

    abstract protected function getSortField(): string;

    abstract protected function getRoute(): string;

    /** The parameter name the edit route reads the id from. */
    abstract protected function getRouteParam(): string;

    /**
     * The row's title and qualifier.
     *
     * @param DataObject $entity
     * @return array{label: string, meta: string}
     */
    abstract protected function describe(DataObject $entity): array;

    /**
     * @param array<int, string|int> $exclude
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query, int $page, int $pageSize, array $exclude): array
    {
        $collection = $this->collection();
        $fields = $this->getSearchFields();

        foreach ($this->terms($query) as $term) {
            $like = ['like' => '%' . $term . '%'];
            $collection->addFieldToFilter($fields, array_fill(0, count($fields), $like));
        }

        $excludeIds = $this->ids($exclude);
        if ($excludeIds !== []) {
            $collection->addFieldToFilter($this->getIdField(), ['nin' => $excludeIds]);
        }

        $collection->setOrder($this->getSortField(), 'ASC');
        $collection->setPageSize($pageSize);
        $collection->setCurPage(max(1, $page));

        return $this->rows($collection);
    }

    /**
     * @param array<int, string|int> $values
     * @return array<int, array<string, mixed>>
     */
    public function resolve(array $values): array
    {
        $ids = $this->ids($values);
        if ($ids === []) {
            return [];
        }

        $collection = $this->collection();
        $collection->addFieldToFilter($this->getIdField(), ['in' => $ids]);

        return $this->rows($collection);
    }

    /**
     * Narrow the collection before any filter is added, for sources that list only part of a
     * table.
     *
     * @param AbstractDb $collection
     * @return void
     */
    protected function prepare(AbstractDb $collection): void
    {
    }

    /**
     * @return AbstractDb
     */
    private function collection(): AbstractDb
    {
        /** @var AbstractDb $collection */
        $collection = $this->objectManager->create($this->getCollectionName());
        $this->prepare($collection);

        return $collection;
    }

    /**
     * @param AbstractDb $collection
     * @return array<int, array<string, mixed>>
     */
    private function rows(AbstractDb $collection): array
    {
        $rows = [];
        $column = $this->unqualified($this->getIdField());

        foreach ($collection as $entity) {
            $id = (int) $entity->getData($column);
            $described = $this->describe($entity);

            $rows[] = [
                'id' => $id,
                'label' => $described['label'],
                'meta' => $described['meta'],
                'url' => $this->urlBuilder->getUrl($this->getRoute(), [$this->getRouteParam() => $id]),
            ];
        }

        return $rows;
    }

    /**
     * @param string $field
     * @return string
     */
    private function unqualified(string $field): string
    {
        $dot = strrpos($field, '.');

        return $dot === false ? $field : substr($field, $dot + 1);
    }

    /**
     * @param string $query
     * @return array<int, string>
     */
    private function terms(string $query): array
    {
        $parts = preg_split('/\s+/u', trim($query)) ?: [];

        return array_values(array_filter($parts, static fn (string $t): bool => $t !== ''));
    }

    /**
     * Ids as integers, zero included: customer group 0 (NOT LOGGED IN) is a real, editable row.
     *
     * @param array<int, string|int> $values
     * @return array<int, int>
     */
    private function ids(array $values): array
    {
        $ids = [];

        foreach ($values as $value) {
            if (is_int($value) ? $value >= 0 : ctype_digit((string) $value)) {
                $ids[] = (int) $value;
            }
        }

        return array_values(array_unique($ids));
    }
}
