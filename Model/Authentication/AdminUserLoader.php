<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Authentication;

use Magento\User\Model\ResourceModel\User\CollectionFactory;
use Magento\User\Model\User;

class AdminUserLoader
{
    public function __construct(
        private readonly CollectionFactory $userCollectionFactory
    ) {}

    public function loadByUsername(string $username): ?User
    {
        $collection = $this->userCollectionFactory->create();
        $collection->addFieldToFilter('username', $username);
        $collection->setPageSize(1);

        /** @var User|null $user */
        $user = $collection->getFirstItem();
        return $user && $user->getId() ? $user : null;
    }

    public function loadById(int $userId): ?User
    {
        $collection = $this->userCollectionFactory->create();
        $collection->addFieldToFilter('user_id', $userId);
        $collection->setPageSize(1);

        /** @var User|null $user */
        $user = $collection->getFirstItem();
        return $user && $user->getId() ? $user : null;
    }
}
