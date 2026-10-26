<?php

declare(strict_types=1);

namespace Nebula\LandingPage\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Component\Model\Selection\SelectionSourceRegistry;

/**
 * Turns a hub's stored page ids into the rows the selection component shows as chips.
 *
 * The same shape as PageProducts, one field over: the picker stores identifiers and the form has
 * to show names, so the source that searched for them hydrates them again.
 */
class PageHub implements ArgumentInterface
{
    private const SOURCE = 'nebula_landing_page';

    public function __construct(private readonly SelectionSourceRegistry $sources)
    {
    }

    /**
     * @param int[]|string[]|null $pageIds
     * @return array<int, array<string, mixed>> rows in the order the merchant put them
     */
    public function getSelectedPages(?array $pageIds): array
    {
        $ids = array_values(array_filter(
            array_map('intval', $pageIds ?? []),
            static fn (int $id): bool => $id > 0
        ));

        if ($ids === [] || !$this->sources->has(self::SOURCE)) {
            return [];
        }

        $rows = $this->sources->get(self::SOURCE)->resolve($ids);

        // resolve() answers in collection order, and the merchant's order is the hub's order.
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) ($row['page_id'] ?? 0)] = $row;
        }

        $ordered = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $ordered[] = $byId[$id];
            }
        }

        return $ordered;
    }
}
