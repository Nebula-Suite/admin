<?php

declare(strict_types=1);

namespace Nebula\Grid\Model;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Nebula\Component\Model\DataProviderResolver;
use Nebula\Component\Model\Event\GridDataEvent;

/**
 * Turns a grid definition + request into the `{items, totalCount}` payload.
 *
 * Keeps the request-shape logic (page/sort/filters/search extraction) out
 * of {@see \Nebula\Grid\Block\Grid}.
 *
 * After the provider returns data, fires `nebula_grid_data_fetched_after` with
 * a typed {@see GridDataEvent} so observers can mutate items / totalCount
 * before render.
 */
class GridDataLoader
{
    public function __construct(
        private readonly DataProviderResolver $dataProviderResolver,
        private readonly EventManagerInterface $eventManager
    ) {
    }

    /**
     * @param array<string, mixed> $definition
     * @param array<string, mixed> $filters Resolved filters (explicit request param, else the
     *      current default view's, else none) — see {@see \Nebula\Grid\Block\Grid::getActiveFilters()}.
     *      Not read from $request: the caller has already resolved precedence.
     * @return array{items: array<int, array<string, mixed>>, totalCount: int, error?: bool}
     */
    public function load(
        array $definition,
        RequestInterface $request,
        int $page,
        int $pageSize,
        string $sort,
        string $sortDir,
        array $filters
    ): array {
        $providerAlias = (string) ($definition['dataSource']['provider'] ?? '');

        if ($providerAlias === '') {
            return ['items' => [], 'totalCount' => 0];
        }

        $config = $definition['dataSource']['config'] ?? [];
        $config['columns'] = $definition['columns'] ?? [];

        $params = [
            'page' => $page,
            'pageSize' => $pageSize,
            'sort' => $sort,
            'sortDir' => $sortDir,
            'filters' => $filters,
            'search' => (string) $request->getParam('search', ''),
        ];

        $data = $this->dataProviderResolver->fetch($providerAlias, $config, $params);

        $event = new GridDataEvent(
            (string) ($definition['id'] ?? ''),
            $config,
            $params,
            array_values($data['items'] ?? []),
            (int) ($data['totalCount'] ?? 0)
        );
        $this->eventManager->dispatch('nebula_grid_data_fetched_after', ['event' => $event]);

        $result = [
            'items' => $event->getItems(),
            'totalCount' => $event->getTotalCount(),
        ];
        if (!empty($data['error'])) {
            $result['error'] = true;
        }

        return $result;
    }
}
