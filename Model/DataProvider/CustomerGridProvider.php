<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Customer\Model\ResourceModel\Customer\CollectionFactory;
use Nebula\Component\Api\V1\GridDataProviderInterface;
use Nebula\Grid\Model\DataProvider\GridRequestApplier;
use Nebula\Theme\Api\V1\CustomerGridExtensionInterface;

/**
 * Grid data provider for the admin customer listing.
 */
class CustomerGridProvider implements GridDataProviderInterface
{
    /**
     * @param \Magento\Customer\Model\ResourceModel\Customer\CollectionFactory $collectionFactory
     * @param CustomerGridExtensionInterface[] $extensions Packages contributing extra columns.
     *        See CustomerGridExtensionInterface for why this seam exists.
     */
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly GridRequestApplier $applier,
        private readonly array $extensions = []
    ) {
    }

    /**
     * Fetch customer rows and total count for the given grid definition/request.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array{items: array<int, array<string, mixed>>, totalCount: int}
     */
    public function getData(array $config, array $params = []): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addAttributeToSelect([
            'firstname',
            'lastname',
            'email',
            'group_id',
            'created_at',
            'website_id',
            'dob',
            'gender'
        ]);

        /*
         * `name` is a column in the grid definition and not an attribute on the entity, and the
         * grid declares it searchable, filterable and sortable. All three routes end at
         * `_getAttributeConditionSql()`, which asks `getAttribute('name')`, gets nothing, and
         * throws "The name attribute name is invalid" — which is what a customer search did (#42).
         *
         * Declaring it as an expression puts the alias in the collection's `_joinFields`, which
         * every one of those three routes checks BEFORE it asks for an attribute. So the column
         * becomes real SQL and search, filter and sort all work on the whole name rather than on
         * either half: "Ruud van" matches, where an OR across firstname and lastname would not.
         *
         * The attribute list is ignored below because it is typed `string` upstream while the
         * method body opens with `if (!is_array($attribute))`, loops the list and replaces one
         * `{{placeholder}}` per entry. The array is the multi-attribute form; only the docblock
         * disagrees.
         */
        $collection->addExpressionAttributeToSelect(
            'name',
            "TRIM(CONCAT(COALESCE({{firstname}}, ''), ' ', COALESCE({{lastname}}, '')))",
            // @phpstan-ignore-next-line
            ['firstname', 'lastname']
        );

        $collection->joinAttribute(
            'billing_postcode',
            'customer_address/postcode',
            'default_billing',
            null,
            'left'
        );
        $collection->joinAttribute(
            'billing_city',
            'customer_address/city',
            'default_billing',
            null,
            'left'
        );
        $collection->joinAttribute(
            'billing_telephone',
            'customer_address/telephone',
            'default_billing',
            null,
            'left'
        );
        $collection->joinAttribute(
            'billing_country_id',
            'customer_address/country_id',
            'default_billing',
            null,
            'left'
        );

        // Before filters and sort, so an aliased column an extension adds is available to both.
        foreach ($this->extensions as $extension) {
            $extension->extend($collection);
        }

        $columns = $config['columns'] ?? [];

        $search = $params['search'] ?? '';
        if (!empty($search)) {
            $searchFields = [];
            foreach ($columns as $key => $col) {
                if (!empty($col['searchable'])) {
                    $searchFields[] = $key;
                }
            }
            if (!empty($searchFields)) {
                $conditions = [];
                foreach ($searchFields as $field) {
                    $conditions[] = ['attribute' => $field, 'like' => '%' . $search . '%'];
                }
                $collection->addAttributeToFilter($conditions);
            }
        }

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
                    $filterType = $columns[$baseField]['filter'] ?? 'text';
                    if ($filterType === 'date') {
                        if (isset($condition['from'])) {
                            $condition['from'] .= ' 00:00:00';
                        }
                        if (isset($condition['to'])) {
                            $condition['to'] .= ' 23:59:59';
                        }
                        $condition['date'] = true;
                    }
                    $collection->addAttributeToFilter($baseField, $condition);
                }
                continue;
            }

            // An extension gets first refusal. `addAttributeToFilter` only speaks customer
            // attributes, so a contributed column would otherwise throw rather than filter.
            $claimed = false;
            foreach ($this->extensions as $extension) {
                if ($extension->handlesFilter($field)) {
                    $extension->applyFilter($collection, $field, $value);
                    $claimed = true;
                    break;
                }
            }
            if ($claimed) {
                continue;
            }

            $filterType = $columns[$field]['filter'] ?? 'text';
            if ($filterType === 'select') {
                $collection->addAttributeToFilter($field, $value);
            } else {
                $collection->addAttributeToFilter($field, ['like' => '%' . $value . '%']);
            }
        }

        // Sort — only by a declared column, never an arbitrary request field.
        $sort = $params['sort'] ?? '';
        $sortDir = $params['sortDir'] ?? 'asc';
        if ($sort !== '' && isset($columns[$sort])) {
            $collection->setOrder($sort, strtoupper($sortDir) === 'DESC' ? 'DESC' : 'ASC');
        }

        $this->applier->applyPaging($collection, $params);

        $items = [];
        foreach ($collection as $customer) {
            // `name` arrives from the expression above rather than being pasted on here, so the
            // value a row shows is the same value the search matched against.
            $items[] = $customer->getData();
        }

        return [
            'items' => $items,
            'totalCount' => $collection->getSize(),
        ];
    }
}
