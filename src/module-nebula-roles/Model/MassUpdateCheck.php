<?php

declare(strict_types=1);

namespace Nebula\Roles\Model;

use Nebula\Form\Model\Field\FieldAclGuard;

/**
 * Finds the protected attributes in a mass update. It sets a value on every product it names, so an
 * attribute being in there is enough.
 */
class MassUpdateCheck
{
    public function __construct(
        private readonly FieldAclGuard $guard,
        private readonly ActingUser $actingUser
    ) {
    }

    /**
     * @param array<string, mixed> $attributes values by attribute code
     */
    public function firstProtected(array $attributes): ?string
    {
        if ($attributes === [] || $this->actingUser->getUserId() === null) {
            return null;
        }

        $protected = $this->guard->getUneditableAttributes();
        if (!$this->guard->isEditable('price')) {
            $protected = array_merge($protected, PriceRows::PRICE_MODES);
        }

        return array_values(array_intersect(array_map(strval(...), array_keys($attributes)), $protected))[0] ?? null;
    }
}
