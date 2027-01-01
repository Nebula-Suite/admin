<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Catalog\Model\Product\Action;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Roles\Model\MassUpdateCheck;

/**
 * Refuses a mass update of protected attributes where it is written, which is past the product model.
 */
class ProtectMassUpdate
{
    public function __construct(
        private readonly MassUpdateCheck $check
    ) {
    }

    /**
     * @return null
     * @throws AuthorizationException
     */
    public function beforeUpdateAttributes(Action $subject, mixed $productIds, mixed $attrData, mixed $storeId): ?array
    {
        $field = $this->check->firstProtected((array) $attrData);

        if ($field !== null) {
            throw new AuthorizationException(__('Not enough permissions to edit the product field "%1".', $field));
        }

        return null;
    }
}
