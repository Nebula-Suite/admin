<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\Vars;

/**
 * Entity type => {@see VarBuilderInterface} map, wired through di.xml so new
 * "load from a real record" support can be registered without touching this
 * class or its callers.
 */
class VarBuilderRegistry
{
    /**
     * @param VarBuilderInterface[] $builders Keyed by entity type alias (e.g. "order").
     */
    public function __construct(
        private array $builders = []
    ) {
    }

    public function get(string $entityType): ?VarBuilderInterface
    {
        return $this->builders[$entityType] ?? null;
    }

    public function has(string $entityType): bool
    {
        return isset($this->builders[$entityType]);
    }

    /**
     * @return string[] The registered entity type aliases.
     */
    public function entityTypes(): array
    {
        return array_keys($this->builders);
    }
}
