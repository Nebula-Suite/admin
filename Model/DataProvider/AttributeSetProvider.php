<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\ResourceModel\Entity\Attribute\Set\CollectionFactory;
use Nebula\Component\Api\V1\GridDataProviderInterface;
use Nebula\Grid\Model\DataProvider\GridRequestApplier;

/**
 * Grid data provider for the product attribute-set listing.
 */
class AttributeSetProvider implements GridDataProviderInterface
{
    /**
     * @param \Magento\Eav\Model\ResourceModel\Entity\Attribute\Set\CollectionFactory $collectionFactory
     * @param \Magento\Catalog\Model\Product $product
     */
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly Product $product,
        private readonly GridRequestApplier $applier
    ) {
    }

    /**
     * Fetch attribute-set rows and total count for the given grid definition/request.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array{items: array<int, array<string, mixed>>, totalCount: int}
     */
    public function getData(array $config, array $params = []): array
    {
        $collection = $this->collectionFactory->create();
        $collection->setEntityTypeFilter($this->product->getResource()->getTypeId());

        $columns = $config['columns'] ?? [];
        // Filter only on a declared column: the key becomes a database identifier, and
        // GridRequestApplier::declaredFilters() is the one place that guarantee lives
        // (Nebula-Admin#133; CollectionProvider and ProductProvider already hold it).
        $filters = $this->applier->declaredFilters($params, $columns);
        $processedRanges = [];

        foreach ($filters as $field => $value) {
            if ($value === '' || $value === null) {
                continue;
            }

            $baseField = preg_replace('/_(from|to)$/', '', $field);
            if ($baseField !== $field && isset($columns[$baseField])) {
                if (in_array($baseField, $processedRanges, true)) {
                    continue;
                }
                $processedRanges[] = $baseField;
                $condition = [];
                $from = $filters[$baseField . '_from'] ?? '';
                $to = $filters[$baseField . '_to'] ?? '';
                if ($from !== '' && $from !== null) {
                    $condition['from'] = $from;
                }
                if ($to !== '' && $to !== null) {
                    $condition['to'] = $to;
                }
                if (!empty($condition)) {
                    $collection->addFieldToFilter($baseField, $condition);
                }
                continue;
            }

            $filterType = $columns[$field]['filter'] ?? 'text';
            if ($filterType === 'select') {
                $collection->addFieldToFilter($field, $value);
            } else {
                $collection->addFieldToFilter($field, ['like' => '%' . $value . '%']);
            }
        }

        $search = $params['search'] ?? '';
        if (!empty($search)) {
            $searchFields = [];
            foreach ($columns as $key => $col) {
                if (!empty($col['searchable'])) {
                    $searchFields[] = $key;
                }
            }
            if (!empty($searchFields)) {
                $conditions = array_fill(0, count($searchFields), ['like' => '%' . $search . '%']);
                $collection->addFieldToFilter($searchFields, $conditions);
            }
        }

        // Sort — only by a declared column, never an arbitrary request field.
        $sort = $params['sort'] ?? '';
        $sortDir = $params['sortDir'] ?? 'asc';
        if ($sort !== '' && isset($columns[$sort])) {
            $collection->setOrder($sort, strtoupper($sortDir) === 'DESC' ? 'DESC' : 'ASC');
        }

        $this->applier->applyPaging($collection, $params);

        return [
            'items' => $collection->toArray()['items'] ?? [],
            'totalCount' => $collection->getSize(),
        ];
    }
}
