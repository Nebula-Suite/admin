<?php

declare(strict_types=1);

namespace Nebula\Form\Api\V1;

/**
 * Marks store views a store scope field must not offer, because something else
 * already holds them (for example another enabled skin campaign). The field still
 * shows a taken view, focusable but not pickable, with the reason next to it.
 *
 * Purely presentational: the module that owns the rule must still refuse an
 * overlap when the form is saved.
 */
interface StoreScopeAvailabilityInterface
{
    /**
     * Store views already taken for this field, as store view id => short reason
     * ("Spring sale"). The record being edited must not count against itself.
     *
     * @param string $formId Form definition id
     * @param string $fieldKey Field key within that form
     * @param string|null $entityId Edited record id, null on a new record
     * @return array<string, string>
     */
    public function getTaken(string $formId, string $fieldKey, ?string $entityId): array;
}
