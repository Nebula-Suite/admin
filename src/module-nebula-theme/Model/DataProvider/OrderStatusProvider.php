<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Sales\Model\Order\StatusFactory;
use Nebula\Component\Api\V1\DataProviderInterface;

/**
 * Loads an order status (Sales) into the NebulaForm fields. Field keys match the
 * stock save controller params, so the converted form posts to the stock
 * sales/order_status/save unchanged.
 *
 * Only the edit route reaches this provider (the new route has no identifier, so
 * NebulaForm renders declared defaults instead). The `status` code is the
 * entity's primary key; `store_labels` is an array keyed by store view id, which
 * the order_status_labels snippet renders as `store_labels[<id>]` inputs.
 */
class OrderStatusProvider implements DataProviderInterface
{
    public function __construct(
        private readonly StatusFactory $statusFactory
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $statusCode = $params['entityId'] ?? null;

        if ($statusCode === null || $statusCode === '') {
            return [];
        }

        $status = $this->statusFactory->create()->load((string) $statusCode);

        if (!$status->getStatus()) {
            return [];
        }

        return [
            'status' => $status->getStatus(),
            'label' => $status->getLabel(),
            'store_labels' => $status->getStoreLabels(),
        ];
    }
}
