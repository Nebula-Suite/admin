<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Nebula\Theme\Model\Dashboard\Service\DailyFigures;
use Nebula\Theme\Model\Dashboard\Service\OrderStatePolicy;
use Nebula\Theme\Model\Dashboard\Service\PeriodResolver;
use Nebula\Theme\Model\Dashboard\Service\StoreScope;

/**
 * The share of orders in a period whose buyer had ordered before, guests included.
 *
 * An earlier order counts when it has the same customer account or the same email address, in any
 * store view and at any time, unless it was cancelled.
 */
class ReturningCustomersProvider
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly StoreScope $storeScope,
        private readonly OrderStatePolicy $orderStatePolicy,
        private readonly PeriodResolver $periodResolver,
        private readonly DailyFigures $dailyFigures,
    ) {
    }

    /**
     * Rates are percentages, and null without orders: there is no share of nothing.
     *
     * @param int $periodDays
     * @param int|string|array<int|string>|null $storeIds Null for every store view, one id or a list.
     * @return array<string, mixed>
     */
    public function getData(int $periodDays = 30, int|string|array|null $storeIds = null): array
    {
        $period = $this->periodResolver->lastDays($periodDays, $storeIds);
        $since = $this->periodResolver->previous($period)->fromUtc;

        $select = $this->resourceConnection->getConnection()->select();
        $select
            ->from(['o' => $this->resourceConnection->getTableName('sales_order')], [
                'orders' => new \Zend_Db_Expr('COUNT(*)'),
                'returning_orders' => new \Zend_Db_Expr(
                    'SUM(IF(by_email.first_at < o.created_at OR by_account.first_at < o.created_at, 1, 0))'
                ),
            ])
            ->joinLeft(
                ['by_email' => $this->firstOrders('customer_email', $since, $storeIds)],
                'by_email.customer_email = o.customer_email',
                []
            )
            ->joinLeft(
                ['by_account' => $this->firstOrders('customer_id', $since, $storeIds)],
                'by_account.customer_id = o.customer_id',
                []
            );
        $this->orderStatePolicy->filterSelect($select, 'o');
        $this->storeScope->filterSelect($select, 'o.store_id', $storeIds);

        $days = $this->dailyFigures->fetch(
            $select,
            'o.created_at',
            $period,
            ['orders' => 0, 'returning_orders' => 0]
        );
        $current = $this->totals($days['current']);
        $previous = $this->totals($days['previous']);

        return [
            'period_days' => $periodDays,
            'last_updated' => gmdate('c'),
            'summary' => [
                'rate_pct' => $current['rate_pct'],
                'orders' => $current['orders'],
                'returning_orders' => $current['returning_orders'],
                'previous_rate_pct' => $previous['rate_pct'],
                'previous_orders' => $previous['orders'],
                'previous_returning_orders' => $previous['returning_orders'],
                'delta_points' => $current['rate_pct'] !== null && $previous['rate_pct'] !== null
                    ? round($current['rate_pct'] - $previous['rate_pct'], 1)
                    : null,
            ],
            'trend' => $this->trend($days['current']),
            'previous_trend' => $this->trend($days['previous']),
        ];
    }

    /**
     * The first order ever of each buyer who ordered since $since.
     *
     * @param string $buyer The `sales_order` column that identifies the buyer.
     * @param string $since UTC timestamp.
     * @param int|string|array<int|string>|null $storeIds
     * @return Select
     */
    private function firstOrders(string $buyer, string $since, int|string|array|null $storeIds): Select
    {
        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('sales_order');

        $buyers = $connection->select();
        $buyers
            ->from(['recent' => $table], [$buyer])
            ->where('recent.created_at >= ?', $since)
            // Also leaves out '', which would make every order without an address one buyer.
            ->where('LENGTH(recent.' . $buyer . ') > 0');
        $this->storeScope->filterSelect($buyers, 'recent.store_id', $storeIds);

        $first = $connection->select();
        $first
            ->from(['f' => $table], [$buyer, 'first_at' => new \Zend_Db_Expr('MIN(f.created_at)')])
            ->where('f.' . $buyer . ' IN (?)', $buyers)
            ->group('f.' . $buyer);
        $this->orderStatePolicy->filterSelect($first, 'f');

        return $first;
    }

    /**
     * @param list<array<string, mixed>> $days
     * @return array{orders: int, returning_orders: int, rate_pct: float|null}
     */
    private function totals(array $days): array
    {
        $orders = (int) array_sum(array_column($days, 'orders'));
        $returning = (int) array_sum(array_column($days, 'returning_orders'));

        return [
            'orders' => $orders,
            'returning_orders' => $returning,
            'rate_pct' => $this->rate($returning, $orders),
        ];
    }

    /**
     * @param list<array<string, mixed>> $days
     * @return list<array<string, mixed>>
     */
    private function trend(array $days): array
    {
        return array_map(
            fn (array $day): array => $day + ['rate_pct' => $this->rate($day['returning_orders'], $day['orders'])],
            $days
        );
    }

    private function rate(int $returning, int $orders): ?float
    {
        return $orders > 0 ? round($returning / $orders * 100, 1) : null;
    }
}
