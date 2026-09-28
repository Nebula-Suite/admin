<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine;

/**
 * Questions the dispatcher asks about a transformed definition before mounting it.
 */
class DefinitionInspector
{
    /**
     * Whether the definition is a form that would render no inputs at all.
     *
     * A form laid out through `layout` nodes keeps its fields there and is never called fieldless.
     *
     * @param array<string, mixed> $definition
     * @return bool
     */
    public function isFieldlessForm(array $definition): bool
    {
        if (!array_key_exists('fieldsets', $definition) || isset($definition['layout'])) {
            return false;
        }

        $fieldsets = is_array($definition['fieldsets']) ? $definition['fieldsets'] : [];
        foreach ($fieldsets as $fieldset) {
            if (is_array($fieldset) && !empty($fieldset['fields'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the definition is a grid that would render no columns at all.
     *
     * A form (fieldsets or layout) is judged by {@see isFieldlessForm()} instead.
     *
     * @param array<string, mixed> $definition
     * @return bool
     */
    public function isColumnlessGrid(array $definition): bool
    {
        if (array_key_exists('fieldsets', $definition) || isset($definition['layout'])) {
            return false;
        }

        return empty($definition['columns']) || !is_array($definition['columns']);
    }
}
