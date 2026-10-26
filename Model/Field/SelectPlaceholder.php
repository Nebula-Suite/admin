<?php

declare(strict_types=1);

namespace Nebula\Form\Model\Field;

/**
 * Whether a select needs Nebula's "-- Please Select --" row. Like core, it does not when the
 * option source already offers an empty value of its own, or the select shows two empty choices.
 */
class SelectPlaceholder
{
    /**
     * @param iterable<mixed> $options a source's rows: `['value' => .., 'label' => ..]` or scalars
     * @return bool false when a selectable row already has an empty value
     */
    public static function needed(iterable $options): bool
    {
        foreach ($options as $option) {
            $value = is_array($option) ? ($option['value'] ?? null) : $option;
            if (is_array($value) || (is_array($option) && ($option['group'] ?? false) === true)) {
                continue;
            }
            if ($value === null || (string) $value === '') {
                return false;
            }
        }
        return true;
    }
}
