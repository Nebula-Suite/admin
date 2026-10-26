<?php

declare(strict_types=1);

namespace Nebula\Passkey\Api\V1;

use Magento\Framework\Exception\CouldNotDeleteException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Passkey\Api\V1\Data\CustomerCredentialInterface;

interface CustomerCredentialRepositoryInterface
{
    /**
     * @throws NoSuchEntityException
     */
    public function getById(int $entityId): CustomerCredentialInterface;

    /**
     * @throws NoSuchEntityException
     */
    public function getByCredentialId(string $credentialId): CustomerCredentialInterface;

    /**
     * @return CustomerCredentialInterface[]
     */
    public function getByCustomerId(int $customerId): array;

    /**
     * @throws CouldNotSaveException
     */
    public function save(CustomerCredentialInterface $credential): CustomerCredentialInterface;

    /**
     * @throws CouldNotDeleteException
     */
    public function delete(CustomerCredentialInterface $credential): bool;

    public function countByCustomerId(int $customerId): int;
}
