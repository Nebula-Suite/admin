<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Store view names for the grid's Store Views cell.
 */
class StoreNames implements ArgumentInterface
{
    /** @var array<int, string>|null */
    private ?array $names = null;

    public function __construct(private readonly StoreManagerInterface $storeManager)
    {
    }

    /**
     * @param mixed $storeIds the row's store_ids
     * @return string[] names, or one entry saying every store view
     */
    public function names(mixed $storeIds): array
    {
        $ids = is_array($storeIds) ? array_map('intval', $storeIds) : [];
        if (in_array(0, $ids, true)) {
            return [(string) __('All Store Views')];
        }

        $names = $this->all();

        return array_values(array_filter(array_map(static fn (int $id): ?string => $names[$id] ?? null, $ids)));
    }

    /**
     * @return array<int, string>
     */
    private function all(): array
    {
        if ($this->names === null) {
            $this->names = [];
            foreach ($this->storeManager->getStores() as $store) {
                $this->names[(int) $store->getId()] = (string) $store->getName();
            }
        }

        return $this->names;
    }
}
