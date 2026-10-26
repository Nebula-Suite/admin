<?php

declare(strict_types=1);

namespace Nebula\Theme\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Component\Model\Event\GridDataEvent;

/**
 * Enriches the Reviews grid rows with the two columns the vendor grid computed
 * in PHP renderers rather than from a DB field:
 *   - author_type: Customer (has customer_id) / Administrator (store 0) / Guest.
 *   - visible_in:  the store view names the review is shown in (from the
 *     addStoreData() `stores` array).
 *
 * Runs on `nebula_grid_data_fetched_after` and only for the review grids, so the
 * generic CollectionProvider stays free of entity-specific logic.
 */
class ReviewGridColumns implements ObserverInterface
{
    private const GRID_IDS = ['review_product', 'review_product_pending'];

    public function __construct(
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        // The loader dispatches with ['event' => $gridDataEvent], and
        // Observer::getEvent() returns that data key, so this is the
        // GridDataEvent directly.
        $event = $observer->getEvent();
        if (!$event instanceof GridDataEvent || !in_array($event->getGridId(), self::GRID_IDS, true)) {
            return;
        }

        $items = $event->getItems();
        foreach ($items as &$item) {
            $item['author_type'] = $this->authorType($item);
            $item['visible_in'] = $this->storeNames($item['stores'] ?? []);
        }
        unset($item);

        $event->setItems($items);
    }

    /**
     * @param array<string, mixed> $item
     * @return string
     */
    private function authorType(array $item): string
    {
        if (!empty($item['customer_id'])) {
            return 'customer';
        }

        return (int) ($item['store_id'] ?? 0) === 0 ? 'administrator' : 'guest';
    }

    /**
     * @param mixed $stores
     * @return string
     */
    private function storeNames($stores): string
    {
        if (!is_array($stores) || $stores === []) {
            return '';
        }

        $names = [];
        foreach ($stores as $id) {
            $id = (int) $id;
            if ($id === 0) {
                $names[] = (string) __('All Store Views');
                continue;
            }
            try {
                $names[] = $this->storeManager->getStore($id)->getName();
            } catch (\Throwable) {
                $names[] = (string) $id;
            }
        }

        return implode(', ', array_values(array_unique($names)));
    }
}
