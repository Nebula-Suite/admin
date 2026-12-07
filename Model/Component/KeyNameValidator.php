<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Component;

/**
 * Enforces every `propertyNames` pattern the Nebula schemas declare, because the
 * JSON Schema library never does.
 *
 * `nebula:lint` validates in justinrainbow/json-schema's default mode, whose legacy
 * constraint chain contains no `propertyNames` constraint under any draft, so every
 * key-name rule in every schema silently accepts anything (#172). The library's
 * per-draft strict path does implement the keyword, but it throws on our 2020-12
 * declaration and is broken in two further ways measured on 6.11.0: its pattern
 * matcher wraps regexes in naive `/` delimiters (every pattern containing a slash
 * self-destructs), and it misreads schema-valued `additionalProperties` as "none
 * allowed". So the rules are enforced here instead.
 *
 * The patterns are READ FROM THE SCHEMA, never copied into PHP: they vary per
 * location (fieldset keys allow dashes, field keys do not, appearance keys allow
 * dashes but not underscores), and a copied pattern would drift from the schema
 * text as invisibly as the schema itself was inert. This class walks schema and
 * data in parallel — properties, schema-valued additionalProperties, items,
 * allOf/anyOf/oneOf branches, local `#/...` refs and cross-document refs — and
 * wherever the schema node declares `propertyNames.pattern` over an object the
 * data actually has, tests the keys.
 *
 * Lives beside ReferenceValidator for the same reason it does: `nebula:lint`
 * needs a Magento install and never runs in CI, while the unit suite runs
 * anywhere, so the rule must be a class the suite can reach.
 */
class KeyNameValidator
{
    /**
     * Validate every schema-declared key-name rule against a decoded definition.
     *
     * @param array<string, mixed> $definition decoded definition JSON
     * @param \stdClass $schema decoded schema for the definition's kind
     * @param array<string, \stdClass> $documents schema documents keyed by the URIs
     *        cross-document refs use, e.g. "https://docs.nebula-suite.io/schemas/form.v1.json"
     * @return list<string> human-readable errors prefixed with their JSON pointer; empty when valid
     */
    public function validate(array $definition, \stdClass $schema, array $documents = []): array
    {
        return array_map(
            static fn (array $v): string => sprintf('[%s] key "%s" does not match %s', $v['pointer'], $v['key'], $v['pattern']),
            $this->violations($definition, $schema, $documents)
        );
    }

    /**
     * The same result in structured form, for callers that filter against the baseline.
     *
     * @param array<string, mixed> $definition decoded definition JSON
     * @param \stdClass $schema decoded schema for the definition's kind
     * @param array<string, \stdClass> $documents schema documents keyed by cross-document ref URI
     * @return list<array{pointer: string, key: string, pattern: string}>
     */
    public function violations(array $definition, \stdClass $schema, array $documents = []): array
    {
        $errors = [];
        $this->walk($schema, $definition, '#', $schema, $documents, [], $errors);

        return $errors;
    }

    /**
     * @param array<string, \stdClass> $documents
     * @param list<string> $visitedRefs refs already expanded at this data node, against ref cycles
     * @param list<array{pointer: string, key: string, pattern: string}> $errors collected by reference
     */
    private function walk(
        mixed $schema,
        mixed $data,
        string $pointer,
        \stdClass $root,
        array $documents,
        array $visitedRefs,
        array &$errors
    ): void {
        if (!$schema instanceof \stdClass) {
            return;
        }

        if (isset($schema->{'$ref'}) && is_string($schema->{'$ref'})) {
            if (in_array($schema->{'$ref'}, $visitedRefs, true)) {
                return;
            }
            $visitedRefs[] = $schema->{'$ref'};
            [$target, $targetRoot] = $this->resolveRef($schema->{'$ref'}, $root, $documents);
            $this->walk($target, $data, $pointer, $targetRoot, $documents, $visitedRefs, $errors);

            return;
        }

        foreach (['allOf', 'anyOf', 'oneOf'] as $branchKeyword) {
            if (isset($schema->{$branchKeyword}) && is_array($schema->{$branchKeyword})) {
                foreach ($schema->{$branchKeyword} as $branch) {
                    $this->walk($branch, $data, $pointer, $root, $documents, $visitedRefs, $errors);
                }
            }
        }

        if (is_array($data) && !array_is_list($data)) {
            $pattern = $schema->propertyNames->pattern ?? null;
            if (is_string($pattern)) {
                foreach (array_keys($data) as $key) {
                    if (preg_match('~' . str_replace('~', '\~', $pattern) . '~', (string) $key) !== 1) {
                        $errors[] = ['pointer' => $pointer, 'key' => (string) $key, 'pattern' => $pattern];
                    }
                }
            }

            if (isset($schema->properties) && $schema->properties instanceof \stdClass) {
                foreach (get_object_vars($schema->properties) as $name => $propertySchema) {
                    if (array_key_exists($name, $data)) {
                        $this->walk($propertySchema, $data[$name], $pointer . '/' . $name, $root, $documents, [], $errors);
                    }
                }
            }

            if (isset($schema->additionalProperties) && $schema->additionalProperties instanceof \stdClass) {
                $named = isset($schema->properties) && $schema->properties instanceof \stdClass
                    ? array_keys(get_object_vars($schema->properties))
                    : [];
                foreach ($data as $key => $value) {
                    if (!in_array((string) $key, $named, true)) {
                        $this->walk(
                            $schema->additionalProperties,
                            $value,
                            $pointer . '/' . $key,
                            $root,
                            $documents,
                            [],
                            $errors
                        );
                    }
                }
            }
        }

        if (
            is_array($data) && array_is_list($data)
            && isset($schema->items) && $schema->items instanceof \stdClass
        ) {
            foreach ($data as $index => $item) {
                $this->walk($schema->items, $item, $pointer . '/' . $index, $root, $documents, [], $errors);
            }
        }
    }

    /**
     * Resolve a `$ref` to its schema node and the document that node lives in.
     *
     * @param array<string, \stdClass> $documents
     * @return array{0: mixed, 1: \stdClass} the node (null when unresolvable) and its root document
     */
    private function resolveRef(string $ref, \stdClass $root, array $documents): array
    {
        $document = $root;
        $fragment = $ref;

        if (!str_starts_with($ref, '#')) {
            [$uri, $hash] = array_pad(explode('#', $ref, 2), 2, '');
            if (!isset($documents[$uri])) {
                return [null, $root];
            }
            $document = $documents[$uri];
            $fragment = '#' . $hash;
        }

        $node = $document;
        foreach (array_filter(explode('/', ltrim($fragment, '#/'))) as $segment) {
            $segment = str_replace(['~1', '~0'], ['/', '~'], $segment);
            if (!$node instanceof \stdClass || !isset($node->{$segment})) {
                return [null, $document];
            }
            $node = $node->{$segment};
        }

        return [$node, $document];
    }
}
