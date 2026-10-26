<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Sales\Model\ResourceModel\Order\Status\CollectionFactory as StatusCollectionFactory;
use Magento\Sales\Model\ResourceModel\Status\CollectionFactory as StatusStateCollectionFactory;
use Nebula\Component\Api\V1\GridDataProviderInterface;
use Nebula\Grid\Model\DataProvider\GridRequestApplier;

/**
 * Grid data provider for the Order Status listing.
 *
 * One row per status (unlike the stock grid, which joins
 * sales_order_status_state and repeats a status once per assigned state). The
 * assigned states are aggregated into a single read-only `states` column so the
 * listing stays clean. Per-assignment flags (is_default, visible_on_front) are
 * edited on the Assign form, where they are unambiguous.
 */
class OrderStatusGridProvider implements GridDataProviderInterface
{
    /** @var array<int, string> Fields the grid may sort on. */
    private const SORTABLE = ['status', 'label'];

    public function __construct(
        private readonly StatusCollectionFactory $statusCollectionFactory,
        private readonly StatusStateCollectionFactory $statusStateCollectionFactory,
        private readonly GridRequestApplier $applier
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array{items: array<int, array<string, mixed>>, totalCount: int}
     */
    public function getData(array $config, array $params = []): array
    {
        $collection = $this->statusCollectionFactory->create();

        $filters = $params['filters'] ?? [];
        foreach ($filters as $field => $value) {
            if ($value === '' || $value === null || !in_array($field, ['status', 'label'], true)) {
                continue;
            }
            $collection->addFieldToFilter($field, ['like' => '%' . $value . '%']);
        }

        $search = trim((string) ($params['search'] ?? ''));
        if ($search !== '') {
            $collection->addFieldToFilter(
                ['status', 'label'],
                [
                    ['like' => '%' . $search . '%'],
                    ['like' => '%' . $search . '%'],
                ]
            );
        }

        $sort = (string) ($params['sort'] ?? '');
        $sortDir = strtoupper((string) ($params['sortDir'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        if (in_array($sort, self::SORTABLE, true)) {
            $collection->setOrder($sort, $sortDir);
        }

        $totalCount = (int) $collection->getSize();

        $this->applier->applyPaging($collection, $params);

        $statesByStatus = $this->getStatesByStatus();
        $items = [];

        foreach ($collection as $status) {
            $data = $status->getData();
            $code = (string) $status->getStatus();
            $list = $statesByStatus[$code] ?? [];
            // `states` is the flat string (export / plain fallback);
            // `states_list` drives the chip renderer + per-state unassign.
            $data['states'] = implode(', ', array_column($list, 'title'));
            $data['states_list'] = $list;
            $items[] = $data;
        }

        return [
            'items' => $items,
            'totalCount' => $totalCount,
        ];
    }

    /**
     * Build a map of status code => list of {state, title} assignment rows.
     *
     * @return array<string, array<int, array{state: string, title: string}>>
     */
    private function getStatesByStatus(): array
    {
        $map = [];

        foreach ($this->statusStateCollectionFactory->create() as $row) {
            $state = (string) $row->getState();
            if ($state === '') {
                continue;
            }

            $code = (string) $row->getStatus();
            $title = ucwords(str_replace('_', ' ', $state));

            foreach ($map[$code] ?? [] as $existing) {
                if ($existing['state'] === $state) {
                    continue 2;
                }
            }

            $map[$code][] = ['state' => $state, 'title' => $title];
        }

        return $map;
    }
}
