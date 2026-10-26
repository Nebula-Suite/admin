<?php

declare(strict_types=1);

namespace Nebula\Form\Model;

use Magento\Framework\ObjectManagerInterface;
use Nebula\Form\Api\V1\FieldValidatorInterface;

class Validator
{
    public function __construct(
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    public function validate(array $data, array $definition): array
    {
        $errors = [];

        foreach ($this->declaredFields($definition) as $fieldKey => $fieldConfig) {
            $value = $this->fieldValue($data, (string) ($fieldConfig['submitName'] ?? $fieldKey));
            $rules = $fieldConfig['validation'] ?? [];

            if (!empty($rules['required']) || !empty($fieldConfig['required'])) {
                if ($value === null || $value === [] || (is_string($value) && trim($value) === '')) {
                    $errors[$fieldKey] = ($fieldConfig['label'] ?? $fieldKey) . ' is required';
                    continue;
                }
            }

            if ($value === null || $value === '') {
                continue;
            }

            $error = $this->validateField($fieldKey, $value, $rules, $fieldConfig);

            if ($error !== null) {
                $errors[$fieldKey] = $error;
            }
        }

        return $errors;
    }

    /**
     * Every field the definition declares, in either dialect, as key => config.
     *
     * A form describes its fields as a flat map of `fieldsets` or as a `layout` tree whose nodes
     * name field keys and whose per-field config lives in `overrides.fields`. This validator read
     * only the fieldsets, so a layout-tree form was submitted with no server-side validation at
     * all while its client-side rules still ran — the shape that makes a rule look enforced right
     * up until someone posts around the browser.
     *
     * `AllowedFieldsCollector` had the mirror-image blind spot (tree only, never fieldsets), which
     * is why neither was noticed: the two halves of one save path each understood the half of the
     * schema the other did not.
     *
     * Fieldsets win a collision. A fieldset entry is the whole config; an `overrides` entry is a
     * patch over a field the tree names, so it is the weaker statement of the two.
     *
     * @param array<string, mixed> $definition
     * @return array<string, array<string, mixed>>
     */
    private function declaredFields(array $definition): array
    {
        $fields = [];

        $names = [];
        $this->collectLayoutFieldNames((array) ($definition['layout'] ?? []), $names);
        $overrides = (array) ($definition['overrides']['fields'] ?? []);

        foreach ($names as $name) {
            $config = $overrides[$name] ?? [];
            if (is_array($config) && !empty($config['$remove'])) {
                continue;
            }
            $fields[$name] = is_array($config) ? $config : [];
        }

        foreach ((array) ($definition['fieldsets'] ?? []) as $fieldset) {
            if (!is_array($fieldset)) {
                continue;
            }

            foreach ((array) ($fieldset['fields'] ?? []) as $fieldKey => $fieldConfig) {
                $fields[(string) $fieldKey] = is_array($fieldConfig) ? $fieldConfig : [];
            }
        }

        return $fields;
    }

    /**
     * @param array<int, mixed> $nodes
     * @param array<int, string> $names
     */
    private function collectLayoutFieldNames(array $nodes, array &$names): void
    {
        foreach ($nodes as $node) {
            if (!is_array($node)) {
                continue;
            }

            foreach ((array) ($node['fields'] ?? []) as $field) {
                if (is_string($field) && $field !== '') {
                    $names[] = $field;
                }
            }

            if (!empty($node['children']) && is_array($node['children'])) {
                $this->collectLayoutFieldNames($node['children'], $names);
            }
        }
    }

    private function fieldValue(array $data, string $name): mixed
    {
        if (array_key_exists($name, $data)) {
            return $data[$name];
        }
        foreach (preg_split('/[\[\]]+/', rtrim($name, ']')) ?: [] as $part) {
            if (!is_array($data) || !array_key_exists($part, $data)) {
                return null;
            }
            $data = $data[$part];
        }
        return $data;
    }

    private function matchesPattern(string $pattern, string $value): bool
    {
        // Bare regular-expression source is shared with JavaScript. Retain slash-delimited legacy rules.
        $expression = preg_match('~^/.+/[imsu]*$~s', $pattern)
            ? $pattern
            : '~' . str_replace('~', '\\~', $pattern) . '~u';
        return @preg_match($expression, $value) === 1;
    }

    private function validateField(string $fieldKey, mixed $value, array $rules, array $fieldConfig): ?string
    {
        $label = $fieldConfig['label'] ?? $fieldKey;

        $numeric = !empty($rules['number']) || !empty($rules['integer']) || !empty($rules['digits'])
            || isset($rules['min']) || isset($rules['max']);
        if (
            $numeric && (!is_scalar($value) || is_bool($value) || !is_numeric($value)
                || !is_finite((float) $value))
        ) {
            return sprintf('%s must be a number', $label);
        }
        if (!empty($rules['integer']) && !preg_match('/^[+-]?[0-9]+$/D', (string) $value)) {
            return sprintf('%s must be an integer', $label);
        }
        if (!empty($rules['digits']) && !preg_match('/^[0-9]+$/D', (string) $value)) {
            return sprintf('%s must contain digits only', $label);
        }


        if (isset($rules['minLength']) && is_string($value) && mb_strlen($value) < (int) $rules['minLength']) {
            return sprintf('%s must be at least %d characters', $label, $rules['minLength']);
        }

        if (isset($rules['maxLength']) && is_string($value) && mb_strlen($value) > (int) $rules['maxLength']) {
            return sprintf('%s must not exceed %d characters', $label, $rules['maxLength']);
        }

        if (isset($rules['pattern']) && (!is_scalar($value) || !$this->matchesPattern((string) $rules['pattern'], (string) $value))) {
            return sprintf('%s has an invalid format', $label);
        }

        if (isset($rules['min']) && is_numeric($value) && (float) $value < (float) $rules['min']) {
            return sprintf('%s must be at least %s', $label, $rules['min']);
        }

        if (isset($rules['max']) && is_numeric($value) && (float) $value > (float) $rules['max']) {
            return sprintf('%s must not exceed %s', $label, $rules['max']);
        }

        if (isset($rules['email']) && $rules['email'] && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return sprintf('%s must be a valid email address', $label);
        }

        if (isset($rules['custom']) && is_string($rules['custom'])) {
            $customValidator = $this->objectManager->get($rules['custom']);

            if ($customValidator instanceof FieldValidatorInterface) {
                return $customValidator->validate($fieldKey, $value, $rules);
            }
        }

        return null;
    }
}
