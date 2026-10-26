<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\Vars;

/**
 * Resolves the preview vars for a real record by delegating to the
 * {@see VarBuilderInterface} registered for the template's entity type.
 */
class RecordVarsProvider
{
    public function __construct(
        private readonly VarBuilderRegistry $registry
    ) {
    }

    /**
     * @return array<string, mixed> Empty when the entity type has no registered
     *     builder, no record id was given, or the record could not be loaded.
     */
    public function provide(string $entityType, string $recordId, int $storeId): array
    {
        if ($recordId === '') {
            return [];
        }

        $builder = $this->registry->get($entityType);
        if ($builder === null) {
            return [];
        }

        return $builder->build($recordId, $storeId);
    }
}
