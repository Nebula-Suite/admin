<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * ViewModel for the `order_status_labels` snippet. Exposes the frontend store
 * views (the admin store id 0 is excluded — order status labels are per store
 * view only) for the per-store label editor. In single store mode this yields
 * just the default store view, matching the stock form.
 */
class OrderStatusLabels implements ArgumentInterface
{
    public function __construct(
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @return list<StoreInterface>
     */
    public function getStores(): array
    {
        return array_values($this->storeManager->getStores(false));
    }
}
