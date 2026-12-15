<?php

declare(strict_types=1);

namespace Nebula\Passkey\Api\V1;

use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Passkey\Api\V1\Data\AdminCredentialInterface;

interface AdminCredentialRepositoryInterface
{
    /**
     * @throws NoSuchEntityException
     */
    public function getById(int $entityId): AdminCredentialInterface;

    /**
     * @throws NoSuchEntityException
     */
    public function getByCredentialId(string $credentialId): AdminCredentialInterface;

    /**
     * @return AdminCredentialInterface[]
     */
    public function getByAdminUserId(int $adminUserId): array;

    /**
     * @throws CouldNotSaveException
     */
    public function save(AdminCredentialInterface $credential): AdminCredentialInterface;

    /**
     * @throws CouldNotDeleteException
     */
    public function delete(AdminCredentialInterface $credential): bool;

    /**
     * @throws CouldNotDeleteException
     * @throws NoSuchEntityException
     */
    public function deleteById(int $entityId): bool;

    public function countByAdminUserId(int $adminUserId): int;
}
