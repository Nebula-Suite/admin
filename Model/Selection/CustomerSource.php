<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Selection;

use Magento\Backend\Model\UrlInterface;
use Magento\Customer\Model\ResourceModel\Customer\CollectionFactory;
use Nebula\Component\Api\V1\SelectionSourceInterface;

/**
 * Customers as searchable records, under the alias `customer`.
 *
 * Written for the Cmd-K palette, where typing an email is the commonest thing an admin does and
 * until now the palette answered it with the Customers *grid* at best. Registered in the same
 * registry the product picker uses, so it is also a picker source for anything that needs to
 * choose a customer, and the ACL below is checked once by the search endpoint for both callers.
 *
 * Matching is per term, over email and both name parts, so "jane doe" needs "jane" to hit one
 * column and "doe" another rather than both landing in the same one. A single `LIKE '%jane doe%'`
 * over three columns matches nothing at all for the most natural thing anyone types.
 *
 * Read from the customer entity rather than `customer_grid_flat`. The flat table is an indexer
 * output, so on an install with the indexer on schedule a customer created five minutes ago is
 * not in it — and a launcher that cannot find the customer you just made is worse than no
 * launcher. Five rows off an indexed email column is not a query worth denormalising for.
 *
 * `url` and `meta` are what put a row in the palette: the palette renders any selection-source
 * row that carries a `url`, titles it from `label`/`name`/`title` (the key order
 * {@see \Nebula\Grid\Model\PickerLabelResolver} already established) and files it under
 * the group label with `meta` as the qualifier. A picker ignores both keys.
 */
class CustomerSource implements SelectionSourceInterface
{
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly UrlInterface $urlBuilder
    ) {
    }

    /**
     * The resource guarding the destination these rows link to:
     * `Magento\Customer\Controller\Adminhtml\Index` and therefore its `Edit` action.
     */
    public function getAclResource(): string
    {
        return 'Magento_Customer::manage';
    }

    /**
     * @param string $query
     * @param int $page
     * @param int $pageSize
     * @param array<int, string|int> $exclude customer ids
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query, int $page, int $pageSize, array $exclude): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addNameToSelect();
        $collection->addAttributeToSelect('email');

        // Each term must match somewhere; which column it matches is free. Repeating
        // addAttributeToFilter() ANDs the groups, and an array of conditions inside one call ORs
        // them, which is exactly one term per group.
        foreach ($this->terms($query) as $term) {
            $like = '%' . $term . '%';
            $collection->addAttributeToFilter([
                ['attribute' => 'email', 'like' => $like],
                ['attribute' => 'firstname', 'like' => $like],
                ['attribute' => 'lastname', 'like' => $like],
            ]);
        }

        $excludeIds = $this->ids($exclude);
        if ($excludeIds !== []) {
            $collection->addAttributeToFilter('entity_id', ['nin' => $excludeIds]);
        }

        $collection->setPageSize($pageSize);
        $collection->setCurPage(max(1, $page));

        return $this->rows($collection);
    }

    /**
     * @param array<int, string|int> $values customer ids
     * @return array<int, array<string, mixed>>
     */
    public function resolve(array $values): array
    {
        $ids = $this->ids($values);
        if ($ids === []) {
            return [];
        }

        $collection = $this->collectionFactory->create();
        $collection->addNameToSelect();
        $collection->addAttributeToSelect('email');
        $collection->addAttributeToFilter('entity_id', ['in' => $ids]);

        return $this->rows($collection);
    }

    /**
     * @param \Magento\Customer\Model\ResourceModel\Customer\Collection $collection
     * @return array<int, array<string, mixed>>
     */
    private function rows($collection): array
    {
        $rows = [];

        foreach ($collection as $customer) {
            $id = (int) $customer->getId();
            $email = (string) $customer->getEmail();

            $rows[] = [
                'id' => $id,
                'name' => trim((string) $customer->getName()) ?: $email,
                'email' => $email,
                'meta' => $email,
                'url' => $this->urlBuilder->getUrl('customer/index/edit', ['id' => $id]),
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, string>
     */
    private function terms(string $query): array
    {
        $parts = preg_split('/\s+/u', trim($query)) ?: [];

        return array_values(array_filter($parts, static fn (string $t): bool => $t !== ''));
    }

    /**
     * @param array<int, string|int> $values
     * @return array<int, int>
     */
    private function ids(array $values): array
    {
        $ids = array_map('intval', $values);

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }
}
