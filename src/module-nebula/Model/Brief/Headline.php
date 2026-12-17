<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Brief;

use Magento\Framework\App\ResourceConnection;
use Magento\Sales\Model\Order;
use Nebula\Core\Api\V1\BriefScopeInterface;

/**
 * Revenue and order count for the Brief headline, read live from sales_order rather
 * than the report aggregates, which only fill after a statistics refresh.
 */
class Headline
{
    /** Presets hide or show the headline under this id, like a block. */
    public const ID = 'headline';
    public const ACL_RESOURCE = 'Magento_Sales::sales_order';

    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * @param BriefScopeInterface $scope
     * @return array{revenue: float, orders: int, previous_revenue: float, previous_orders: int}
     *         revenue in base currency, canceled orders excluded
     */
    public function getFigures(BriefScopeInterface $scope): array
    {
        [$revenue, $orders] = $this->sum($scope, $scope->getPeriodStart(), $scope->getPeriodEnd());
        [$previousRevenue, $previousOrders] = $this->sum($scope, $scope->getPreviousStart(), $scope->getPreviousEnd());

        return [
            'revenue' => $revenue,
            'orders' => $orders,
            'previous_revenue' => $previousRevenue,
            'previous_orders' => $previousOrders,
        ];
    }

    /**
     * @param BriefScopeInterface $scope
     * @param \DateTimeImmutable $from
     * @param \DateTimeImmutable $to
     * @return array{0: float, 1: int}
     */
    private function sum(BriefScopeInterface $scope, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $connection = $this->resource->getConnection('sales');
        $select = $connection->select()
            ->from(
                $this->resource->getTableName('sales_order', 'sales'),
                ['revenue' => 'SUM(base_grand_total)', 'orders' => 'COUNT(*)']
            )
            ->where('created_at >= ?', $from->format('Y-m-d H:i:s'))
            ->where('created_at < ?', $to->format('Y-m-d H:i:s'))
            ->where('state <> ?', Order::STATE_CANCELED)
            ->where('store_id IN (?)', $scope->getStoreIds());
        $row = $connection->fetchRow($select) ?: [];

        return [(float) ($row['revenue'] ?? 0), (int) ($row['orders'] ?? 0)];
    }
}
