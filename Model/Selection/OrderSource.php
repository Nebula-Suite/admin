<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Selection;

use Magento\Backend\Model\UrlInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\Collection;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory;
use Nebula\Component\Api\V1\JumpSourceInterface;
use Nebula\Component\Api\V1\SelectionSourceInterface;

/**
 * Orders as searchable records, under the alias `sales_order`.
 *
 * Support staff are handed a number, not a grid. The increment id is the one string an order is
 * known by outside the admin — it is on the confirmation email, the invoice and the customer's
 * message — so it is what the palette has to answer to, together with the customer it belongs to.
 *
 * Four columns are searched per term: the increment id, the customer's email, and both name parts
 * off the order itself rather than off the customer record, because a guest order has no customer
 * record and dropping guest orders from a launcher would be a silent hole exactly where support
 * needs it most.
 *
 * An increment id is zero-padded, so `LIKE '%…%'` rather than an equality test: what someone
 * actually types is the tail they were read over the phone, not the leading zeroes.
 *
 * The row carries enough to tell two orders apart without opening either — the issue's
 * requirement, and a real one, since "#000000123" alone distinguishes nothing but itself.
 * `meta` is the customer, the status and the total, formatted in the ORDER's currency via
 * {@see Order::formatPriceTxt()}: an order placed in USD on a EUR store is a USD order forever,
 * and a launcher that reformats it into store currency is stating a number that was never charged.
 *
 * Newest first. A query that matches several orders from one customer almost always wants the
 * recent one, and the alternative (relevance across a padded numeric string and three name
 * columns) is a score nobody can predict.
 */
class OrderSource implements SelectionSourceInterface, JumpSourceInterface
{
    /** @var array<int, string> */
    private const SEARCH_FIELDS = ['increment_id', 'customer_email', 'customer_firstname', 'customer_lastname'];

    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly UrlInterface $urlBuilder
    ) {
    }

    /**
     * The resource guarding the destination these rows link to.
     * `Magento\Sales\Controller\Adminhtml\Order\View` requires `actions_view`, not the broader
     * `sales_order` that merely opens the grid, and the palette must not offer a row whose click
     * is refused.
     */
    public function getAclResource(): string
    {
        return 'Magento_Sales::actions_view';
    }

    /**
     * @param string $query
     * @param int $page
     * @param int $pageSize
     * @param array<int, string|int> $exclude order entity ids
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query, int $page, int $pageSize, array $exclude): array
    {
        $collection = $this->collectionFactory->create();

        // One OR group per term, ANDed together: "lovelace 0001" must find the order that is
        // both, and a single LIKE over the concatenation would find neither.
        foreach ($this->terms($query) as $term) {
            $like = ['like' => '%' . $term . '%'];
            $collection->addFieldToFilter(
                self::SEARCH_FIELDS,
                array_fill(0, count(self::SEARCH_FIELDS), $like)
            );
        }

        $excludeIds = $this->ids($exclude);
        if ($excludeIds !== []) {
            $collection->addFieldToFilter('entity_id', ['nin' => $excludeIds]);
        }

        $collection->setOrder('entity_id', 'DESC');
        $collection->setPageSize($pageSize);
        $collection->setCurPage(max(1, $page));

        return $this->rows($collection);
    }

    /**
     * @param array<int, string|int> $values order entity ids
     * @return array<int, array<string, mixed>>
     */
    public function resolve(array $values): array
    {
        $ids = $this->ids($values);
        if ($ids === []) {
            return [];
        }

        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('entity_id', ['in' => $ids]);

        return $this->rows($collection);
    }

    /**
     * @param int $id order entity id
     * @return array<int, array<string, mixed>>
     */
    public function findById(int $id): array
    {
        return $this->resolve([$id]);
    }

    /**
     * Orders whose increment id is exactly the term, padding included.
     *
     * @param string $term
     * @return array<int, array<string, mixed>>
     */
    public function findByNumber(string $term): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('increment_id', $term);
        $collection->setOrder('entity_id', 'DESC');

        return $this->rows($collection);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rows(Collection $collection): array
    {
        $rows = [];

        foreach ($collection as $order) {
            /** @var Order $order */
            $id = (int) $order->getId();
            $incrementId = (string) $order->getIncrementId();
            $customerName = $this->customerName($order);
            $status = (string) $order->getStatusLabel();
            $total = (string) $order->formatPriceTxt($order->getGrandTotal());

            $rows[] = [
                'id' => $id,
                'increment_id' => $incrementId,
                'label' => '#' . $incrementId,
                'customer_name' => $customerName,
                'status' => $status,
                'total' => $total,
                'meta' => implode(' · ', array_filter([$customerName, $status, $total])),
                'url' => $this->urlBuilder->getUrl('sales/order/view', ['order_id' => $id]),
            ];
        }

        return $rows;
    }

    private function customerName(Order $order): string
    {
        $name = trim(implode(' ', array_filter([
            (string) $order->getCustomerFirstname(),
            (string) $order->getCustomerLastname(),
        ])));

        // A guest checkout can leave both name fields empty; the email is still there and is
        // still the thing that identifies the buyer.
        return $name !== '' ? $name : (string) $order->getCustomerEmail();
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
