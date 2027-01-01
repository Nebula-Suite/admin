<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Form\Model\Field\FieldAclGuard;

/**
 * The price web API writes straight to the price tables, past the product repository, so each write and
 * delete asks for the price permission itself.
 */
class ProtectPriceStorages
{
    public function __construct(
        private readonly FieldAclGuard $guard,
        private readonly UserContextInterface $userContext
    ) {
    }

    /**
     * @return null
     * @throws AuthorizationException
     */
    public function beforeUpdate(object $subject, mixed $prices): ?array
    {
        return $this->assertMayChange();
    }

    /**
     * @return null
     * @throws AuthorizationException
     */
    public function beforeReplace(object $subject, mixed $prices): ?array
    {
        return $this->assertMayChange();
    }

    /**
     * @return null
     * @throws AuthorizationException
     */
    public function beforeDelete(object $subject, mixed $prices): ?array
    {
        return $this->assertMayChange();
    }

    private function assertMayChange(): ?array
    {
        if ($this->userContext->getUserId() && !$this->guard->isEditable('price')) {
            throw new AuthorizationException(__('Not enough permissions to edit the product field "%1".', 'price'));
        }

        return null;
    }
}
