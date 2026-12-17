<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Brief;

use Magento\Sales\Model\Order;
use Nebula\Core\Api\V1\BriefScopeInterface;

/**
 * Top five products by units sold in the period, with the change against the
 * period before.
 */
class BestsellersProvider extends AbstractProvider
{
    protected const SORT_ORDER = 30;
    private const LIMIT = 5;

    /**
     * @inheritDoc
     */
    public function getId(): string
    {
        return 'bestsellers';
    }

    /**
     * @inheritDoc
     */
    public function getTitle(): string
    {
        return (string) __('What sold');
    }

    /**
     * @inheritDoc
     */
    public function getAclResource(): ?string
    {
        return 'Magento_Sales::sales_order';
    }

    /**
     * @inheritDoc
     */
    public function getRows(BriefScopeInterface $scope): array
    {
        $current = $this->units($scope, $scope->getPeriodStart(), $scope->getPeriodEnd(), self::LIMIT);
        if ($current === []) {
            return [];
        }
        $previous = $this->units(
            $scope,
            $scope->getPreviousStart(),
            $scope->getPreviousEnd(),
            null,
            array_keys($current)
        );

        $rows = [];
        foreach ($current as $productId => $item) {
            $before = (float) ($previous[$productId]['qty'] ?? 0);
            $qty = (float) $item['qty'];
            $rows[] = [
                'label' => (string) $item['name'],
                'value' => $this->count($qty),
                'detail' => $this->change($qty, $before),
                'url' => $this->url->getUrl('catalog/product/edit', ['id' => $productId]),
            ];
        }

        return $rows;
    }

    /**
     * @param BriefScopeInterface $scope
     * @param \DateTimeImmutable $from
     * @param \DateTimeImmutable $to
     * @param int|null $limit
     * @param int[] $productIds
     * @return array<int, array{name: string, qty: string}> keyed by product id
     */
    private function units(
        BriefScopeInterface $scope,
        \DateTimeImmutable $from,
        \DateTimeImmutable $to,
        ?int $limit,
        array $productIds = []
    ): array {
        $connection = $this->connection('sales');
        $select = $connection->select()
            ->from(['i' => $this->table('sales_order_item', 'sales')], [
                'product_id',
                'name' => 'MAX(i.name)',
                'qty' => 'SUM(i.qty_ordered)',
            ])
            ->join(['o' => $this->table('sales_order', 'sales')], 'o.entity_id = i.order_id', [])
            ->where('i.parent_item_id IS NULL')
            ->where('i.product_id IS NOT NULL')
            ->where('o.state <> ?', Order::STATE_CANCELED)
            ->where('o.store_id IN (?)', $scope->getStoreIds())
            ->where('o.created_at >= ?', $this->sqlTime($from))
            ->where('o.created_at < ?', $this->sqlTime($to))
            ->group('i.product_id')
            ->order('qty DESC');
        if ($productIds !== []) {
            $select->where('i.product_id IN (?)', $productIds);
        }
        if ($limit !== null) {
            $select->limit($limit);
        }
        $result = [];
        foreach ($connection->fetchAll($select) as $row) {
            $result[(int) $row['product_id']] = ['name' => (string) $row['name'], 'qty' => (string) $row['qty']];
        }

        return $result;
    }

    /**
     * @param float $now
     * @param float $before
     * @return string
     */
    private function change(float $now, float $before): string
    {
        if ($before <= 0.0) {
            return (string) __('new this period');
        }
        $percent = (int) round(($now - $before) / $before * 100);

        return match (true) {
            $percent > 0 => (string) __('up %1%', $percent),
            $percent < 0 => (string) __('down %1%', abs($percent)),
            default => (string) __('level'),
        };
    }
}
