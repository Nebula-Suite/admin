<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Definition;

use JsonSchema\SchemaStorage;

/** Restores object/list shapes lost when JSON is decoded into PHP arrays. */
class SchemaValueNormalizer
{
    public function normalize(mixed $value, object $schema, SchemaStorage $storage): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        $shapes = $this->shapes($schema, $storage);
        $types = [];
        foreach ($shapes as $shape) {
            foreach ((array) ($shape->type ?? []) as $type) {
                $types[$type] = true;
            }
        }
        $object = isset($types['object']) && !isset($types['array']);
        if (isset($types['object']) === isset($types['array'])) {
            $object = !array_is_list($value);
        }

        $result = $object ? new \stdClass() : [];
        foreach ($value as $key => $child) {
            $children = [];
            foreach ($shapes as $shape) {
                $childSchema = $object
                    ? ($shape->properties->{(string) $key} ?? $shape->additionalProperties ?? null)
                    : ($shape->items ?? null);
                if (is_object($childSchema)) {
                    $children[] = $childSchema;
                }
                if ($object) {
                    foreach (($shape->patternProperties ?? new \stdClass()) as $pattern => $patternSchema) {
                        if (preg_match('~' . str_replace('~', '\\~', $pattern) . '~', (string) $key)) {
                            $children[] = $patternSchema;
                        }
                    }
                }
            }
            $normalized = $this->normalize($child, (object) ['allOf' => $children], $storage);
            if ($object) {
                $result->{(string) $key} = $normalized;
            } else {
                $result[$key] = $normalized;
            }
        }
        return $result;
    }

    /** @return list<object> */
    private function shapes(object $schema, SchemaStorage $storage, array $seen = []): array
    {
        if (isset($schema->{'$ref'})) {
            $ref = $schema->{'$ref'};
            if (isset($seen[$ref])) {
                return [];
            }
            $seen[$ref] = true;
            $schema = $storage->resolveRefSchema($schema);
        }
        $result = [$schema];
        foreach (['allOf', 'anyOf', 'oneOf'] as $keyword) {
            foreach ($schema->{$keyword} ?? [] as $branch) {
                if (is_object($branch)) {
                    array_push($result, ...$this->shapes($branch, $storage, $seen));
                }
            }
        }
        return $result;
    }
}
