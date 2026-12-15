<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Plugin;

use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\DB\Select;

/** MageOS RMA's collection accepts scalar fields only; preserve its mapping for grouped OR search. */
class RmaCollectionFilters
{
    public function aroundAddFieldToFilter(AbstractDb $subject, callable $proceed, mixed $field, mixed $condition = null): mixed
    {
        if (!is_array($field)) {
            return $proceed($field, $condition);
        }
        if ($field === []) {
            return $subject;
        }

        $select = $subject->getSelect();
        $existing = $select->getPart(Select::WHERE);
        $alternatives = [];
        try {
            foreach ($field as $key => $name) {
                $select->setPart(Select::WHERE, []);
                // Let the actual collection map and quote each field/value. Never interpolate request data into SQL.
                $proceed($name, is_array($condition) ? ($condition[$key] ?? null) : null);
                $parts = $select->getPart(Select::WHERE);
                if ($parts !== []) {
                    $alternatives[] = '(' . implode(' ', $parts) . ')';
                }
            }
        } finally {
            // Existing tenant/store/column filters must remain AND-ed with the entire search group.
            $select->setPart(Select::WHERE, $existing);
        }
        if ($alternatives !== []) {
            $select->where(implode(' OR ', $alternatives));
        }
        return $subject;
    }
}
