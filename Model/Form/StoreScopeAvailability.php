<?php

declare(strict_types=1);

namespace Nebula\Form\Model\Form;

use Nebula\Form\Api\V1\StoreScopeAvailabilityInterface;

/**
 * Merges every registered StoreScopeAvailabilityInterface provider. Modules add
 * theirs to the `providers` argument in di.xml.
 */
class StoreScopeAvailability
{
    /**
     * @param array<string, StoreScopeAvailabilityInterface> $providers
     */
    public function __construct(
        private readonly array $providers = []
    ) {
    }

    /**
     * Taken store views for one field, as store view id => reason. When two
     * providers claim the same view, the first registered reason is kept.
     *
     * @param string $formId Form definition id
     * @param string $fieldKey Field key within that form
     * @param string|null $entityId Edited record id, null on a new record
     * @return array<string, string>
     */
    public function getTaken(string $formId, string $fieldKey, ?string $entityId): array
    {
        $taken = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->getTaken($formId, $fieldKey, $entityId) as $viewId => $reason) {
                $taken[(string) $viewId] ??= (string) $reason;
            }
        }

        return $taken;
    }
}
