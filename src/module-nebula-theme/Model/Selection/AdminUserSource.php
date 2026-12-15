<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Selection;

use Magento\Framework\DataObject;
use Magento\User\Model\ResourceModel\User\Collection;

/**
 * Admin users by user name, name or email, under `admin_user`.
 *
 * Gated on the resource that guards the user edit screen, so only a role that already manages
 * admin users finds them here.
 */
class AdminUserSource extends AbstractRecordSource
{
    /** `Magento\User\Controller\Adminhtml\User`, which its Edit action inherits. */
    public function getAclResource(): string
    {
        return 'Magento_User::acl_users';
    }

    protected function getCollectionName(): string
    {
        return Collection::class;
    }

    protected function getIdField(): string
    {
        return 'main_table.user_id';
    }

    protected function getSearchFields(): array
    {
        return ['main_table.username', 'main_table.firstname', 'main_table.lastname', 'main_table.email'];
    }

    protected function getSortField(): string
    {
        return 'main_table.username';
    }

    protected function getRoute(): string
    {
        return 'adminhtml/user/edit';
    }

    protected function getRouteParam(): string
    {
        return 'user_id';
    }

    protected function describe(DataObject $entity): array
    {
        $username = (string) $entity->getData('username');
        $name = trim($entity->getData('firstname') . ' ' . $entity->getData('lastname'));

        return [
            'label' => $name !== '' ? $name : $username,
            'meta' => implode(' · ', array_filter([
                $username,
                $entity->getData('is_active') ? '' : (string) __('Inactive'),
            ])),
        ];
    }
}
