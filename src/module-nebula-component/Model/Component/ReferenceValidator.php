<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Component;

use Nebula\Component\Api\V1\ReferenceResolverRegistryInterface;

/**
 * Checks a component's `references` map against its own fields and the registered resolvers.
 *
 * Lives in its own class rather than inside LintCommand because `nebula:lint` needs a Magento
 * install to run and therefore never runs in CI, while the unit suite does. The command is the
 * caller; this is the rule.
 *
 * Three things can be wrong, and each is silent at runtime: a reference naming a field the
 * component does not have, a type no resolver is registered for, and a `match` the resolver
 * does not support. All three produce an export that looks successful and an import that
 * writes a dangling id.
 *
 * The key-shape check below duplicates the schema's `propertyNames` pattern on purpose.
 * The mechanism, measured on justinrainbow/json-schema 6.11.0 for #172: the library only
 * dispatches per-draft constraint sets (which do implement `propertyNames` for drafts 06, 07
 * and 2019-09) in CHECK_MODE_STRICT, where our 2020-12 declaration throws rather than runs.
 * `nebula:lint` validates in the default mode, whose legacy constraint chain contains no
 * `propertyNames` constraint under ANY draft, so the keyword is read, matched by nothing,
 * and silently succeeds. KeyNameValidator now enforces every declared pattern for the lint;
 * this local check predates it and stays, because this class is also the reference rules'
 * only home and the duplication is one line.
 */
class ReferenceValidator
{
    public function __construct(
        private readonly ReferenceResolverRegistryInterface $registry
    ) {
    }

    /**
     * @param array<string, mixed> $definition decoded component JSON
     * @return list<string> human-readable errors, each prefixed with its JSON pointer; empty when valid
     */
    public function validate(array $definition): array
    {
        $references = $definition['references'] ?? null;
        if (!is_array($references) || $references === []) {
            return [];
        }

        $fieldKeys = $this->fieldKeys($definition);
        $errors    = [];

        foreach ($references as $fieldKey => $reference) {
            $pointer = '#/references/' . $fieldKey;

            if (!is_array($reference)) {
                $errors[] = sprintf('[%s] must be an object', $pointer);
                continue;
            }

            if (preg_match('/^[a-z][a-z0-9_]*$/', (string) $fieldKey) !== 1) {
                $errors[] = sprintf('[%s] is not a valid field key (lowercase, digits and underscores)', $pointer);
                continue;
            }

            if (!in_array((string) $fieldKey, $fieldKeys, true)) {
                $errors[] = sprintf(
                    '[%s] no field "%s" exists on this component (fields: %s)',
                    $pointer,
                    $fieldKey,
                    $fieldKeys === [] ? 'none' : implode(', ', $fieldKeys)
                );
                continue;
            }

            $type = isset($reference['type']) && is_string($reference['type']) ? $reference['type'] : '';
            if ($type === '') {
                $errors[] = sprintf('[%s/type] is required', $pointer);
                continue;
            }

            if (!$this->registry->has($type)) {
                $errors[] = sprintf(
                    '[%s/type] no resolver is registered for reference type "%s" (registered: %s)',
                    $pointer,
                    $type,
                    $this->registeredTypes()
                );
                continue;
            }

            $match = isset($reference['match']) && is_string($reference['match']) ? $reference['match'] : '';
            if ($match === '') {
                $errors[] = sprintf('[%s/match] is required', $pointer);
                continue;
            }

            $supported = $this->registry->get($type)->getSupportedMatches();
            if (!in_array($match, $supported, true)) {
                $errors[] = sprintf(
                    '[%s/match] resolver for "%s" does not support match "%s" (supported: %s)',
                    $pointer,
                    $type,
                    $match,
                    $supported === [] ? 'none' : implode(', ', $supported)
                );
            }
        }

        return $errors;
    }

    /**
     * Every field key the component declares, across all three sections.
     *
     * @param array<string, mixed> $definition
     * @return list<string>
     */
    private function fieldKeys(array $definition): array
    {
        $keys   = [];
        $fields = $definition['fields'] ?? [];

        if (!is_array($fields)) {
            return [];
        }

        foreach ($fields as $section) {
            if (!is_array($section)) {
                continue;
            }
            foreach (array_keys($section) as $key) {
                $keys[] = (string) $key;
            }
        }

        return $keys;
    }

    private function registeredTypes(): string
    {
        $types = array_keys($this->registry->all());
        sort($types);

        return $types === [] ? 'none' : implode(', ', $types);
    }
}
